<?php

/**
 * Plugin Name:       Functionality for Cory theme
 * Plugin URI:        http://fastwp.net/
 * Description:       This plugin contains Cory theme core functionality
 * Version:           1.0.1
 * Author:            FastWP
 * Author URI:        https://fastwp.net/
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       functionality-for-cory-theme
 * Domain Path:       /languages    
 */

/*** If this file is called directly, abort. ***/
if ( !defined( 'WPINC' ) ) {
	die;
}

/*** Define Cory Theme constants ***/

if( !defined( 'CORY_FRAMEWORK_DIR' ) ) {
    define( 'CORY_FRAMEWORK_DIR', 'fastwp-framework' );
}

if( !defined( 'CORY_DIR' ) ) {
    define( 'CORY_DIR', get_template_directory() );
}

if( !defined( 'CORY_URI' ) ) {
    define( 'CORY_URI', get_template_directory_uri() );
}

if( !defined( 'CORY_PLUGIN_DIR' ) ) {
    define( 'CORY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}

/*** Autoload ***/

if( ( $fastwp_cory_autoload = get_template_directory() . '/fastwp-framework/autoload.php' ) && file_exists( $fastwp_cory_autoload ) ) {

    require_once $fastwp_cory_autoload;

    /*** Check if Cory's main class exists ***/

    if( class_exists( 'cory_core_main' ) ) {

        /*** Register shortcodes, custom posts, custom taxonomies ***/

        class cory_main extends cory_core_main {

            private static $shortcodes = array();
            private static $widgets = array();

            /* Manage shortcodes */

            public static function add_new_shortcode( $shortcode = '', $callback = '' ) {
                self::$shortcodes[$shortcode] = $callback;
            }

            public static function remove_shortcode( $shortcode = '' ) {
                if( isset( self::$shortcodes[$shortcode] ) ) {
                    unset( self::$shortcodes[$shortcode] );
                }
            }

            public static function prepare_shortcodes() {
                $files = glob( CORY_PLUGIN_DIR . '/shortcodes/*.php' );
                foreach( $files as $file ) {
                    @require_once $file;
                    $class_name = 'fastwp_cory_shortcodes\\' . str_replace( '.php', '', basename( $file ) );
                    if( class_exists( $class_name ) ) {
                        @new $class_name;
                    }
                }
            }

            public static function list_of_shortcodes() {
                self::prepare_shortcodes();
                return self::$shortcodes;
            }

            public static function register_shortcodes() {
                $shortcodes = self::list_of_shortcodes();
                if( !empty( $shortcodes ) )
                foreach( $shortcodes as $shortcode => $callback ) {
                    add_shortcode( $shortcode, $callback );
                }
            }

            /* Manage widgets */

            public static function add_widget( $widget = '', $callback = '' ) {
                self::$widgets[$widget] = $callback;
            }

            public static function remove_widget( $widget = '' ) {
                if( isset( self::$widgets[$widget] ) ) {
                    unset( self::$widgets[$widget] );
                }
            }

            public static function prepare_widgets() {
                $files = glob( CORY_PLUGIN_DIR . 'widgets/*.php' );
                foreach( $files as $file ) {
                    @require_once $file;
                    $name = str_replace( '.php', '', basename( $file ) );
                    $class_name = 'fastwp_cory_widgets\\' . $name;
                    if( class_exists( $class_name ) ) {
                        self::add_widget( $name, $class_name );
                    }
                }
            }

            public static function list_of_widgets() {
                self::prepare_widgets();
                return self::$widgets;
            }

            public static function register_widgets() {
                $widgets = self::list_of_widgets();
                if( !empty( $widgets ) )
                foreach( $widgets as $widget => $callback ) {
                    register_widget( $callback );
                }
            }

            /* Register custom posts & taxonomies */

            public static function register_custom_posts() {
                $custom_posts = self::list_of_custom_posts();
                if( !empty( $custom_posts ) )
                foreach( $custom_posts as $custom_post_id => $custom_post ) {
                    register_post_type( $custom_post_id, $custom_post );
                }
            }

            public static function register_custom_taxonomies() {
                $custom_taxonomies = self::list_of_custom_taxonomies();
                if( !empty( $custom_taxonomies ) )
                foreach( $custom_taxonomies as $custom_taxonomy_id => $custom_taxonomy ) {
                    register_taxonomy( $custom_taxonomy_id, $custom_taxonomy['post'], $custom_taxonomy );
                }
            }

        }

        /*** List of the custom posts used in Cory Theme ***/

        cory_core_main::add_custom_post( 'fwp_portfolio', 'fwp_project', array(
            'labels' => array(
                'menu_name'         => esc_html__( 'Portfolio', 'cory' ),
                'singular_name'     => esc_html__( 'Portfolio Item', 'cory' ),
                'name'              => esc_html__( 'Portfolio Items', 'cory' )
                )
            )
        );

        /*** List of the custom taxonomies used in Cory Theme ***/

        cory_core_main::add_custom_taxonomy( 'portfolio-category', 'fwp_portfolio', array(
            'labels' => array(
                'menu_name'         => esc_html__( 'Categories', 'cory' ),
                'singular_name'     => esc_html__( 'Category Item', 'cory' ),
                'name'              => esc_html__( 'Category Items', 'cory' )
                )
            )
        );

        // Init filters & actions

        add_action( 'init', array( 'cory_main', 'register_shortcodes' ), 10 );
        add_action( 'widgets_init', array( 'cory_main', 'register_widgets' ) );
        add_action( 'init', array( 'cory_main', 'register_custom_posts' ), 10 );
        add_action( 'init', array( 'cory_main', 'register_custom_taxonomies' ), 10 );

    }

/*** List of metaboxes used in Cory Theme ***/

require_once CORY_PLUGIN_DIR . '/core/metabox.php';

// Page metaboxes

cory_core_metabox::add_fields( array( 'page' ),
    array(
		'id'        => 'portfolio-template-page',
		'title'     => esc_html__( 'Portfolio Template Settings', 'cory' ),
		'context'   => 'normal',
		'priority'  => 'default',
		'autosave'  => false,
    ),
    array(
        array(
                'id'        => 'portfolio_grid',
                'name'      => esc_html__( 'Select', 'cory' ),
                'type'      => 'select',
                'options'   => array(
                                    'masonry'   => esc_html__( 'Masonry', 'cory' ),
                                    '2'         => esc_html__( '2 Columns', 'cory' ),
                                    '3'         => esc_html__( '3 Columns', 'cory' ),
                                )
        ),
        array(
                'id'        => 'portfolio_items_list',
				'type'      => 'post',
				'name'      => esc_html__( 'Display items (default: All)', 'cory' ),
				'post_type' => 'fwp_portfolio',
				'field_type'=> 'checkbox_list'
        )
    )
);

// Portfolio item metaboxes

cory_core_metabox::add_fields( array( 'fwp_portfolio' ),
    array(
		'id'        => '1-portfolio-item-info',
		'title'     => esc_html__( 'Project Info Options', 'cory' ),
		'context'   => 'advanced',
		'priority'  => 'default',
		'autosave'  => false
    ),
    array(
        array(
                'id'        => 'portfolio_item_info',
				'type'      => 'wysiwyg',
				'name'      => esc_html__( 'Text', 'cory' ),
        )
    )
);

cory_core_metabox::add_fields( array( 'fwp_portfolio' ),
    array(
		'id'        => '2-portfolio-item-masonry-options',
		'title'     => esc_html__( 'Masonry Options', 'cory' ),
		'context'   => 'advanced',
		'priority'  => 'default',
		'autosave'  => false
    ),
    array(
        array(
                'id'        => 'portfolio_item_tall',
                'name'      => esc_html__( 'Tall', 'cory' ),
                'type'      => 'select',
                'options'   => array(
                                    0   => esc_html__( 'No', 'cory' ),
                                    1   => esc_html__( 'Yes', 'cory' )
                                )
        ),
        array(
                'id'        => 'portfolio_item_wide',
                'name'      => esc_html__( 'Wide', 'cory' ),
                'type'      => 'select',
                'options'   => array(
                                    0   => esc_html__( 'No', 'cory' ),
                                    1   => esc_html__( 'Yes', 'cory' )
                                )
        )
    )
);

cory_core_metabox::add_fields( array( 'fwp_portfolio' ),
    array(
		'id'        => '3-portfolio-item-gallery',
		'title'     => esc_html__( 'Gallery Options', 'cory' ),
		'context'   => 'advanced',
		'priority'  => 'default',
		'autosave'  => false
    ),
    array(
        array(
                'id'        => 'portfolio_item_gallery',
				'type'      => 'image_advanced',
				'name'      => esc_html__( 'Gallery items', 'cory' ),
        )
    )
);

cory_core_metabox::add_fields( array( 'fwp_portfolio' ),
    array(
		'id'        => '4-portfolio-item-related-works',
		'title'     => esc_html__( 'Related Works Options', 'cory' ),
		'context'   => 'advanced',
		'priority'  => 'default',
		'autosave'  => false
    ),
    array(
        array(
                'id'        => 'portfolio_item_related_works',
				'type'      => 'post',
				'name'      => esc_html__( 'Related items', 'cory' ),
				'post_type' => 'fwp_portfolio',
				'field_type'=> 'checkbox_list'
        )
    )
);

}