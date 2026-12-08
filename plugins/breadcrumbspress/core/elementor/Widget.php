<?php

namespace Dev4Press\Plugin\BreadcrumbsPress\Elementor;

use Elementor\Modules\AtomicWidgets\Controls\Section;
use Elementor\Modules\AtomicWidgets\Controls\Types\Text_Control;
use Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Widget_Base;
use Elementor\Modules\AtomicWidgets\PropTypes\Classes_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Primitives\String_Prop_Type;
use Elementor\Modules\AtomicWidgets\PropTypes\Size_Prop_Type;
use Elementor\Modules\AtomicWidgets\Styles\Style_Definition;
use Elementor\Modules\AtomicWidgets\Styles\Style_Variant;
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
abstract class Widget extends Atomic_Widget_Base {
    protected static function define_props_schema() : array {
        return array(
            'classes' => Classes_Prop_Type::make()->default( array() ),
            'class'   => String_Prop_Type::make()->default( '' ),
        );
    }

    protected function define_atomic_controls() : array {
        return array(Section::make()->set_id( 'advanced' )->set_label( __( 'Advanced', 'breadcrumbspress' ) )->set_items( array(Text_Control::bind_to( 'class' )->set_label( __( 'Additional CSS Class', 'breadcrumbspress' ) )) ));
    }

    protected function define_base_styles() : array {
        return array(
            'base' => Style_Definition::make()->add_variant( Style_Variant::make()->add_prop( 'display', String_Prop_Type::generate( 'flex' ) )->add_prop( 'flex-direction', String_Prop_Type::generate( 'row' ) )->add_prop( 'flex-wrap', String_Prop_Type::generate( 'wrap' ) )->add_prop( 'align-items', String_Prop_Type::generate( 'center' ) )->add_prop( 'gap', Size_Prop_Type::generate( array(
                'size' => 0.5,
                'unit' => 'em',
            ) ) ) ),
        );
    }

    public function get_icon() {
        return 'eicon-navigation-horizontal';
    }

    public function get_keywords() {
        return array(
            'breadcrumbspress',
            'breadcrumbs',
            'navigation',
            'trail',
            'atomic'
        );
    }

    public static function html_tag_follows_link() : bool {
        return false;
    }

    protected function is_dynamic_content() : bool {
        return true;
    }

    public function get_style_depends() {
        return array_merge( parent::get_style_depends(), array('breadcrumbspress-elementor') );
    }

    public function get_script_depends() {
        $depends = parent::get_script_depends();
        return $depends;
    }

    protected function breadcrumb_attributes( array $settings ) : array {
        return array(
            'block_id'  => wp_unique_id( 'elementor-' . sanitize_html_class( $this->get_id() ) . '-' ),
            'class'     => $this->css_classes( $settings['class'] ?? '' ),
            'align'     => '',
            'font_size' => '',
        );
    }

    protected function breadcrumb_type() : string {
        return 'single';
    }

    private function css_classes( string $value ) : string {
        $classes = preg_split( '/\\s+/', trim( $value ) );
        return join( ' ', array_filter( array_map( 'sanitize_html_class', $classes ) ) );
    }

    protected function render_root( string $content, array $settings, array $attributes ) : void {
        $classes = array_merge(
            array(
                'elementor-element',
                'elementor-element-' . $this->get_id(),
                'e-atomic-element',
                'e-' . static::get_element_type(),
                'breadcrumbspress-elementor',
                'breadcrumbspress-block-wrapper',
                'breadcrumbspress-block-' . $this->breadcrumb_type()
            ),
            $this->get_base_styles_dictionary(),
            $settings['classes'] ?? array(),
            array($attributes['class'])
        );
        $this->set_render_attribute( 'breadcrumbs-root', array(
            'class'               => array_filter( $classes ),
            'data-id'             => $this->get_id(),
            'data-element_type'   => $this->get_type(),
            'data-e-type'         => $this->get_type(),
            'data-widget_type'    => $this->get_name() . '.default',
            'data-interaction-id' => $this->get_interaction_id(),
        ) );
        if ( !empty( $settings['_cssid'] ) ) {
            $this->set_render_attribute( 'breadcrumbs-root', 'id', $settings['_cssid'] );
        }
        echo '<div ' . $this->get_render_attribute_string( 'breadcrumbs-root' ) . '>' . $content . '</div>';
    }

}
