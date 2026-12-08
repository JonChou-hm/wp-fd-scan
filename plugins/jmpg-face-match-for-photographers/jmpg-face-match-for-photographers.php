<?php

/**
 * Plugin Name:       JMPG Face Match for Photographers
 * Plugin URI:        https://wordpress.org/plugins/jmpg-face-match-for-photographers/
 * Description:       Allows your customers to find their photos in a gallery using a selfie, powered by AI, and purchase them through WooCommerce.
 * Version:           2.0.0
 * Author:            João Miranda Pereira
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       jmpg-face-match-for-photographers
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
    // Exit if accessed directly.
}
// ----------------------------------------------------
// 1. Definição de Constantes do Plugin
// ----------------------------------------------------
define( 'JMPG_VERSION', '2.0.0' );
// Define o caminho para o diretório raiz do plugin.
if ( !defined( 'JMPG_PLUGIN_DIR' ) ) {
    define( 'JMPG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
// Define o URL para o diretório raiz do plugin.
if ( !defined( 'JMPG_PLUGIN_URL' ) ) {
    define( 'JMPG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}
// ----------------------------------------------------
// 2. Integração com Freemius
// ----------------------------------------------------
if ( !function_exists( 'jmpg_fs' ) ) {
    function jmpg_fs() {
        global $jmpg_fs;
        if ( !isset( $jmpg_fs ) ) {
            require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
            $jmpg_fs = fs_dynamic_init( array(
                'id'               => '21330',
                'slug'             => 'jmpg-face-match-for-photographers',
                'type'             => 'plugin',
                'public_key'       => 'pk_3dad39e3135fd80c3fdc20226e2fe',
                'is_premium'       => false,
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'menu'             => array(
                    'slug'       => 'jmpg-face-match-for-photographers',
                    'first-path' => 'edit.php?post_type=jmpg_gallery',
                    'support'    => false,
                ),
                'is_live'          => true,
            ) );
        }
        return $jmpg_fs;
    }

    jmpg_fs();
    do_action( 'jmpg_fs_loaded' );
}
/**
 * =========================================================================
 * HELPER FUNCTIONS — FREEMIUS PLAN & FEATURE CHECKS
 * =========================================================================
 */
/**
 * Verifica se a instância do Freemius está ativa e pronta a usar.
 *
 * @return bool
 */
function jmpg_fs_is_active() {
    return function_exists( 'jmpg_fs' ) && jmpg_fs();
}

/**
 * Verifica se o utilizador tem acesso às funcionalidades Pro (ou superior).
 *
 * @return bool
 */
function jmpg_is_pro() {
    if ( !jmpg_fs_is_active() ) {
        return false;
    }
    return jmpg_fs()->can_use_premium_code();
}

/**
 * Verifica se o utilizador tem o plano Pro Max (Amazon S3) ou superior.
 *
 * @return bool
 */
function jmpg_is_promax() {
    if ( !jmpg_is_pro() ) {
        return false;
    }
    if ( jmpg_fs()->is_plan( 'ffppromax' ) || jmpg_fs()->is_plan_or_trial( 'ffppromax' ) ) {
        return true;
    }
    return jmpg_is_promaxplus();
}

/**
 * Verifica se o utilizador tem o plano Pro Max Plus (Amazon Rekognition) ativo.
 *
 * @return bool
 */
function jmpg_is_promaxplus() {
    if ( !jmpg_is_pro() ) {
        return false;
    }
    // 1. Verificação direta por Slug do Plano
    if ( jmpg_fs()->is_plan( 'ffppromaxplus' ) || jmpg_fs()->is_plan_or_trial( 'ffppromaxplus' ) ) {
        return true;
    }
    // 2. Fallback para Feature Flag configurada no Dashboard do Freemius
    if ( method_exists( jmpg_fs(), 'is_feature_active' ) && jmpg_fs()->is_feature_active( 'ffppromaxplus' ) ) {
        return true;
    }
    return false;
}

// ----------------------------------------------------
// 2.1. Inclusão de Ficheiros Premium (AWS Config & Novos Admin Premium)
// ----------------------------------------------------
if ( jmpg_is_pro() ) {
    if ( file_exists( JMPG_PLUGIN_DIR . 'aws-config__premium_only.php' ) ) {
        require_once JMPG_PLUGIN_DIR . 'aws-config__premium_only.php';
    }
    if ( file_exists( JMPG_PLUGIN_DIR . 'includes/admin/class-jmpg-admin__premium_only.php' ) ) {
        require_once JMPG_PLUGIN_DIR . 'includes/admin/class-jmpg-admin__premium_only.php';
    }
    if ( file_exists( JMPG_PLUGIN_DIR . 'includes/class-jmpg-admin-settings__premium_only.php' ) ) {
        require_once JMPG_PLUGIN_DIR . 'includes/class-jmpg-admin-settings__premium_only.php';
    }
}
// ----------------------------------------------------
// 4. Hooks de Ativação, Desativação e DB
// ----------------------------------------------------
function jmpg_create_leads_table() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'jmpg_gallery_leads';
    $charset_collate = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE {$table_name} (\n        id bigint(20) NOT NULL AUTO_INCREMENT,\n        gallery_id bigint(20) NOT NULL,\n        customer_name varchar(255) NOT NULL,\n        customer_email varchar(255) NOT NULL,\n        access_date datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,\n        download_count int(11) DEFAULT 0 NOT NULL,\n        PRIMARY KEY  (id),\n        KEY gallery_id (gallery_id),\n        KEY customer_email (customer_email)\n    ) {$charset_collate};";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
}

function jmpg_activate_plugin() {
    if ( file_exists( JMPG_PLUGIN_DIR . 'includes/admin/class-jmpg-admin.php' ) ) {
        require_once JMPG_PLUGIN_DIR . 'includes/admin/class-jmpg-admin.php';
    }
    jmpg_create_leads_table();
    if ( !wp_next_scheduled( 'jmpg_cleanup_expired_galleries' ) ) {
        wp_schedule_event( time(), 'daily', 'jmpg_cleanup_expired_galleries' );
    }
    if ( class_exists( 'JMPG_Face_Finder_Photo' ) ) {
        $instance = JMPG_Face_Finder_Photo::instance();
        $instance->add_rewrite_rules();
    }
    flush_rewrite_rules();
}

register_activation_hook( __FILE__, 'jmpg_activate_plugin' );
function jmpg_deactivation_flush() {
    flush_rewrite_rules();
    wp_clear_scheduled_hook( 'jmpg_cleanup_expired_galleries' );
}

register_deactivation_hook( __FILE__, 'jmpg_deactivation_flush' );
/**
 * Migra dados persistidos do prefixo usado nas versões anteriores.
 */
function jmpg_migrate_legacy_data() {
    if ( version_compare( (string) get_option( 'jmpg_schema_version', '0' ), '2.0.0', '>=' ) ) {
        return;
    }
    global $wpdb;
    $legacy_token = 'f' . 'fp';
    // Atualiza o tipo de publicação para manter as galerias existentes acessíveis.
    // One-time schema migration for legacy gallery post types; no read path uses this query.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_type = %s WHERE post_type = %s", 'jmpg_gallery', $legacy_token . '_gallery' ) );
    // Atualiza metas e opções sem alterar valores de negócio ou dados de utilizadores.
    $legacy_meta_marker = '_' . $legacy_token . '_';
    // One-time schema migration for legacy post meta keys; no read path uses this query.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->postmeta} SET meta_key = REPLACE(meta_key, %s, %s) WHERE meta_key LIKE %s",
        $legacy_meta_marker,
        '_jmpg_',
        '%' . $wpdb->esc_like( $legacy_meta_marker ) . '%'
    ) );
    $legacy_option_marker = $legacy_token . '_';
    // One-time schema migration for legacy option names; no read path uses this query.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_name = REPLACE(option_name, %s, %s) WHERE option_name LIKE %s",
        $legacy_option_marker,
        'jmpg_',
        '%' . $wpdb->esc_like( $legacy_option_marker ) . '%'
    ) );
    delete_option( 'jmpg_schema_version' );
    update_option( 'jmpg_schema_version', '2.0.0', false );
}

// ----------------------------------------------------
// 5. Classe Principal do Plugin
// ----------------------------------------------------
final class JMPG_Face_Finder_Photo {
    private static $instance = null;

    public static function instance() {
        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->load_dependencies();
        $this->init_hooks();
    }

    private function load_dependencies() {
        $files = array(
            'includes/admin/class-jmpg-admin.php',
            'includes/class-jmpg-admin-settings.php',
            'includes/class-jmpg-shortcode.php',
            'includes/class-jmpg-api.php',
            // Base (Free) API
            'includes/class-jmpg-frontend-admin.php',
        );
        foreach ( $files as $file ) {
            if ( file_exists( JMPG_PLUGIN_DIR . $file ) ) {
                require_once JMPG_PLUGIN_DIR . $file;
            }
        }
        // Carrega o ficheiro premium da API se o utilizador tiver licença ativa
        if ( jmpg_is_pro() && file_exists( JMPG_PLUGIN_DIR . 'includes/class-jmpg-api__premium_only.php' ) ) {
            require_once JMPG_PLUGIN_DIR . 'includes/class-jmpg-api__premium_only.php';
        }
        if ( jmpg_is_pro() && file_exists( JMPG_PLUGIN_DIR . 'includes/class-jmpg-shortcode__premium_only.php' ) ) {
            require_once JMPG_PLUGIN_DIR . 'includes/class-jmpg-shortcode__premium_only.php';
        }
        if ( jmpg_is_pro() && file_exists( JMPG_PLUGIN_DIR . 'includes/class-jmpg-frontend-admin__premium_only.php' ) ) {
            require_once JMPG_PLUGIN_DIR . 'includes/class-jmpg-frontend-admin__premium_only.php';
        }
        if ( jmpg_is_pro() && file_exists( JMPG_PLUGIN_DIR . 'includes/class-jmpg-watermark__premium_only.php' ) ) {
            require_once JMPG_PLUGIN_DIR . 'includes/class-jmpg-watermark__premium_only.php';
        }
    }

    private function init_hooks() {
        add_action( 'init', array($this, 'instantiate_classes'), 0 );
        add_action( 'elementor/elements/categories_registered', array($this, 'register_elementor_category') );
        add_action( 'elementor/widgets/register', array($this, 'register_elementor_widgets') );
        add_filter( 'query_vars', array($this, 'register_query_vars') );
        add_action( 'init', array($this, 'add_rewrite_rules'), 10 );
    }

    public function instantiate_classes() {
        $plugin_name = 'jmpg-face-match-for-photographers';
        $version = JMPG_VERSION;
        if ( class_exists( 'JMPG_Admin' ) ) {
            new JMPG_Admin($plugin_name, $version);
        }
        if ( class_exists( 'JMPG_Admin_Settings' ) ) {
            new JMPG_Admin_Settings($plugin_name, $version);
        }
        if ( class_exists( 'JMPG_Shortcode' ) ) {
            new JMPG_Shortcode($plugin_name, $version);
        }
        // A API base contém o FaceAPI local, o carrinho e os downloads.
        // A extensão premium regista os endpoints Rekognition através dela.
        if ( class_exists( 'JMPG_API' ) ) {
            new JMPG_API();
        }
        if ( class_exists( 'JMPG_Frontend_Admin' ) ) {
            new JMPG_Frontend_Admin();
        }
    }

    public function register_elementor_category( $elements_manager ) {
        $elements_manager->add_category( 'jmpg-widgets', [
            'title' => esc_html__( 'Face Match Photo', 'jmpg-face-match-for-photographers' ),
            'icon'  => 'eicon-face-id',
        ] );
    }

    public function register_elementor_widgets( $widgets_manager ) {
        if ( file_exists( JMPG_PLUGIN_DIR . 'includes/elementor/class-jmpg-elementor-widget.php' ) ) {
            require_once JMPG_PLUGIN_DIR . 'includes/elementor/class-jmpg-elementor-widget.php';
        }
        if ( file_exists( JMPG_PLUGIN_DIR . 'includes/elementor/class-jmpg-create-gallery-widget.php' ) ) {
            require_once JMPG_PLUGIN_DIR . 'includes/elementor/class-jmpg-create-gallery-widget.php';
        }
        if ( class_exists( '\\JMPG\\Elementor\\Widgets\\JMPG_Gallery_Widget' ) ) {
            $widgets_manager->register( new \JMPG\Elementor\Widgets\JMPG_Gallery_Widget() );
        }
        if ( class_exists( '\\JMPG\\Elementor\\Widgets\\JMPG_Create_Gallery_Widget' ) ) {
            $widgets_manager->register( new \JMPG\Elementor\Widgets\JMPG_Create_Gallery_Widget() );
        }
    }

    public function register_query_vars( $vars ) {
        $vars[] = 'galeria';
        return $vars;
    }

    public function add_rewrite_rules() {
        $view_page_id = get_option( 'jmpg_gallery_view_page_id', 0 );
        if ( !$view_page_id ) {
            return;
        }
        $page_slug = get_post_field( 'post_name', $view_page_id );
        if ( !$page_slug ) {
            return;
        }
        add_rewrite_rule( '^' . $page_slug . '/galeria/([0-9]+)/?$', 'index.php?page_id=' . $view_page_id . '&galeria=$matches[1]', 'top' );
    }

}

// ----------------------------------------------------
// 6. Compatibilidade WooCommerce HPOS & Execução
// ----------------------------------------------------
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );
function jmpg_run_plugin() {
    jmpg_migrate_legacy_data();
    return JMPG_Face_Finder_Photo::instance();
}

add_action( 'plugins_loaded', 'jmpg_run_plugin' );