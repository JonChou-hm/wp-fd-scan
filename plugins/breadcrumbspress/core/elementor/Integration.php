<?php

namespace Dev4Press\Plugin\BreadcrumbsPress\Elementor;

use Dev4Press\Plugin\BreadcrumbsPress\Pro\Elementor\Multi;
use Elementor\Modules\AtomicWidgets\Elements\Base\Atomic_Widget_Base;
use Elementor\Modules\AtomicWidgets\Module;
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
final class Integration {
    private $ready = null;

    private function __construct() {
        add_action( 'elementor/widgets/register', array($this, 'register_widgets') );
        add_action( 'elementor/preview/enqueue_styles', array($this, 'enqueue_preview_assets') );
        add_action( 'elementor/editor/after_enqueue_scripts', array($this, 'enqueue_editor_assets') );
    }

    public static function instance() : Integration {
        static $instance = null;
        if ( $instance === null ) {
            $instance = new Integration();
        }
        return $instance;
    }

    private function atomic_ready() : bool {
        if ( is_null( $this->ready ) ) {
            $this->ready = class_exists( Atomic_Widget_Base::class ) && class_exists( Module::class ) && method_exists( Atomic_Widget_Base::class, 'get_atomic_settings' ) && is_callable( array(Module::class, 'is_active') ) && Module::is_active();
        }
        return $this->ready;
    }

    private function multi_ready() : bool {
        return false;
    }

    public function register_widgets( $manager ) : void {
        if ( !$this->atomic_ready() ) {
            return;
        }
        $manager->register( new Single() );
        if ( $this->multi_ready() ) {
            $manager->register( new Multi() );
        }
    }

    public function enqueue_preview_assets() : void {
        if ( $this->atomic_ready() ) {
            if ( !wp_style_is( 'breadcrumbspress' ) ) {
                breadcrumbspress()->enqueue_files();
            }
            wp_enqueue_style( 'breadcrumbspress-elementor' );
        }
    }

    public function enqueue_editor_assets() : void {
        if ( $this->atomic_ready() ) {
            $asset_file = (include BREADCRUMBSPRESS_PATH . 'build/elementor.asset.php');
            wp_enqueue_script(
                'breadcrumbspress-elementor-editor',
                BREADCRUMBSPRESS_URL . 'build/elementor.js',
                array_merge( $asset_file['dependencies'], array('elementor-editor') ),
                $asset_file['version'],
                true
            );
            wp_localize_script( 'breadcrumbspress-elementor-editor', 'breadcrumbspressElementor', array(
                'widgetTypes' => ( $this->multi_ready() ? array('breadcrumbspress-single', 'breadcrumbspress-multi') : array('breadcrumbspress-single') ),
            ) );
        }
    }

}
