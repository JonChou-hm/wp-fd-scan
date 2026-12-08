<?php
/**
 * Plugin Name:       Enstract SEO
 * Plugin URI:        https://www.bluearray.co.uk/enstract/
 * Description:       Enstract is the best tool to extract entities from your content and improve SEO and UX. Enstract leverages Google’s Natural Language Processing (NLP) technology to extract the entities (people, places and things) associated with content to categorise (or cluster) your posts and/or pages.
    
 WordPress already has categories and tags you can add, though Enstract will instead tell you what categories are best for your content based on these entities and their salience (a way to measure the content relevancy).
 * Version:           1.0
 * Requires at least: 5.2
 * Requires PHP:      7.2
 * Author:            Blue Array SEO, Adapt Digital
 * Author URI:        https://www.bluearray.co.uk/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       enstract-seo
 */
require __DIR__ . '/vendor/autoload.php';

class Enstract {
     function __construct() {

        require plugin_dir_path( __FILE__ ) . 'vendor/autoload.php';
        define('ENSTRACT_PLUGIN_PATH', dirname(__FILE__));
        define('ENSTRACT_PLUGIN_URL', plugins_url('', __FILE__));
        require_once(dirname(__FILE__) . '/app/Controllers/EnstractInit.php');
        add_action('admin_menu', array($this, 'register_menu'));
        add_action( 'wp_trash_post', array($this, 'my_trash_action' ));
        add_action( 'init', array($this, 'createTaxonomy'));
     }

     public static function init() {
        // register_activation_hook(__FILE__, array('Enstract', 'activate_enstract'));
        define('ENSTRACT_PLUGIN_PATH', dirname(__FILE__));

        register_activation_hook(__FILE__, function() {
            $activator = new EnstractActivator();
            $activator->activate();
        });

        register_deactivation_hook(__FILE__, function () {
            $deactivator = new EnstractDeactivator();
            $deactivator->deactivate();
        });
     }

     public static function activate_enstract() {
        $activator = new EnstractActivator();
        $activator->activate();
     }

    public static function deactivate_enstract() {
        $deactivator = new EnstractDeactivator();
        $deactivator->deactivate();
     }

    public function createTaxonomy() {
        // Add new taxonomy, make it hierarchical
        $labels = array(
            'name'              => _x( 'Entities', 'Entities', 'textdomain' ),
            'singular_name'     => _x( 'Entity', 'Entity', 'textdomain' ),
            'search_items'      => __( 'Search Entities', 'textdomain' ),
            'all_items'         => __( 'All Entities', 'textdomain' ),
            'edit_item'         => __( 'Edit Entity', 'textdomain' ),
            'update_item'       => __( 'Update Entity', 'textdomain' ),
            'view_item'         => __( 'View Entity', 'text_domain' ),
            'add_new_item'      => __( 'Add New Entity', 'textdomain' ),
            'new_item_name'     => __( 'New Entity Name', 'textdomain' ),
            'menu_name'         => __( 'Entities', 'textdomain' ),
        );
     
        $args = array(
            'labels'                     => $labels,
            'hierarchical'               => true,
            'public'                     => true,
            'show_ui'                    => true,
            'show_admin_column'          => true,
            'show_in_nav_menus'          => true,
            'show_tagcloud'              => true,
            'show_in_menu'  => false,
            'meta_box_cb' => false,
            'rewrite' => array( 'slug' => 'entities', 'with_front' => true),
        );
 
        register_taxonomy( 'entities', array( 'post' ), $args );
    }

    public function register_menu () {
        if (is_admin()) {
            $menu = new RegisterMenu();
            $menu->Enstract_Menu();
        }
    }

    function my_trash_action( $post_id ) {
        $entities = new EntitiesCore;
        $entities->DeleteEntityPost($post_id);
    }
}

$enstract = new Enstract;
$enstract->init();

function auto_insert_after_post() {
    $content = get_the_content();
    $content .= '<p style="text-align:center;"><a href="https://www.bluearray.co.uk/enstract/" target="_blank">Entity Extraction by Blue Array’s ‘Enstract’ Plugin</a></p>';
    return $content;
}

add_filter( 'taxonomy_template', function ( $template )
{
     $current_term = get_queried_object();

     if($current_term->taxonomy == 'entities') {
        add_filter("the_content", "auto_insert_after_post");
     }
});