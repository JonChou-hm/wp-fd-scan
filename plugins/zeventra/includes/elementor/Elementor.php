<?php 

namespace Zeventra;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use Elementor\Plugin;
use Zeventra\Elementor\Controls\DragDrop;
use Zeventra\Elementor\Widgets;

class Elementor {

    public function __construct() {
        add_action( 'elementor/controls/controls_registered', [ $this, 'register_control' ] );
        add_action( 'elementor/widgets/register', [ $this, 'register_widget' ] );
        add_action( 'elementor/init', [ $this, 'register_category' ] );
        add_action( 'elementor/editor/before_enqueue_scripts', [ $this, 'zozo_enqueue_editor_ele_styles' ] );
        add_action( 'elementor/preview/enqueue_scripts', [ $this, 'enqueue_preview_calendar_assets' ] );
        add_action( 'elementor/preview/enqueue_styles', [ $this, 'enqueue_preview_calendar_assets' ] );
    }

    /**
     * Ensure FullCalendar assets are available in Elementor preview iframe
     * when the page contains the Full Calendar widget.
     *
     * @return void
     */
    public function enqueue_preview_calendar_assets() {
        if ( ! class_exists( '\Zeventra\Assets' ) ) {
            return;
        }
        $assets = \Zeventra\Assets::get_instance();
        $assets->register_frontend_assets();
        if ( method_exists( $assets, 'needs_calendar_assets' ) && $assets->needs_calendar_assets() ) {
            $assets->request_calendar_assets();
        }
    }

    public function register_category() {
        Plugin::instance()->elements_manager->add_category(
            'zozo-elements',
            [
                'title' => __( 'Zeventra Widgets', 'zeventra' ),
                'icon'  => 'fa fa-plug',
            ]
        );
    }

    public function zozo_enqueue_editor_ele_styles() {
        wp_enqueue_style(
            'zozo-ec-ele-icon',
            ZEVENTRA_PLUGIN_URL . 'includes/elementor/css/elementor-icons.css',
            [],
            ZEVENTRA_VERSION
        );
    }

    public function register_control( $controls_manager ) {
        require_once ZEVENTRA_PLUGIN_DIR . 'includes/elementor/controls/DragDrop.php';
        $controls_manager->register_control( 'dragdrop', new DragDrop() );
    }
    
    public function register_widget( $widgets_manager ) {
        require_once ZEVENTRA_PLUGIN_DIR . 'includes/elementor/controls/Widget_Styles.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/event-grid.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/event-list.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/event-masonry.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/event-slider.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/event-masonry-filter.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/organizer-grid-list.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/organizer-slider.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/location-grid-list.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/location-slider.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/taxnomy-grid-list.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/taxnomy-slider.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/event-countdown.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/event-schedules.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/event-sponsors.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/event-comingsoon-page.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/event-pricing.php';
        require_once ZEVENTRA_PLUGIN_DIR. 'includes/elementor/widgets/events-map.php';

        $widgets_manager->register( new Widgets\Event_Grid() );
        $widgets_manager->register( new Widgets\Event_List() );
        $widgets_manager->register( new Widgets\Event_Masonry() );
        $widgets_manager->register( new Widgets\Event_Slider() );
        $widgets_manager->register( new Widgets\Event_Masonry_Filter() );
        $widgets_manager->register( new Widgets\Organizer_Grid() );
        $widgets_manager->register( new Widgets\Organizer_Slider() );
        $widgets_manager->register( new Widgets\Location_Grid() );
        $widgets_manager->register( new Widgets\Location_Slider() );
        $widgets_manager->register( new Widgets\Taxnomy_Grid() );
        $widgets_manager->register( new Widgets\Taxnomy_Slider() );
        $widgets_manager->register( new Widgets\Event_Countdown() );
        $widgets_manager->register( new Widgets\Event_Schedule() );
        $widgets_manager->register( new Widgets\Event_Sponsors() );
        $widgets_manager->register( new Widgets\Coming_Soon() );
        $widgets_manager->register( new Widgets\Event_Pricing() );
        $widgets_manager->register( new Widgets\Events_Map() );
    }

}

if ( did_action( 'elementor/loaded' ) ) {
    $zozo_elementor = new Elementor();
} else {
    add_action( 'elementor/loaded', function() {
        $zozo_elementor = new Elementor();
    });
}