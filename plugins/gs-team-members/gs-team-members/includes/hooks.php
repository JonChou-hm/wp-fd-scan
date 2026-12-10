<?php

namespace GSTEAM;

if (!defined('ABSPATH')) exit;

class Hooks {

    public function __construct() {
        add_action( 'in_admin_header', [$this, 'disable_admin_notices'], PHP_INT_MAX );
        add_action( 'do_meta_boxes', [ $this, 'change_image_box' ] );        
        add_filter( 'admin_post_thumbnail_html', [ $this, 'img_size_note' ], 10, 3 );        
        add_filter( 'single_template', [ $this, 'single_template' ], -1 );
        add_filter( 'archive_template', [ $this, 'archive_template' ], -1 );
        add_filter( 'plugin_action_links_' . plugin_basename(GSTEAM_PLUGIN_FILE), [ $this, 'pro_link' ] );
        add_action( 'init', [ $this, 'plugin_update_version' ], 0 );
        add_action( 'plugins_loaded', [ $this, 'plugin_loaded' ] );
        add_action( 'init', [ $this, 'GS_flush_rewrite_rules' ] );
        add_filter( 'excerpt_length', [ $this, 'excerpt_length' ], 99999 );
        add_action( 'plugins_loaded', [ $this, 'i18n'] );
        add_filter( 'jetpack_content_options_featured_image_exclude_cpt', [$this, 'jetpack__featured_image_exclude_cpt']);
        add_action( 'admin_menu', array( $this, 'register_sub_menu') );

        add_filter( 'post_type_archive_link', [ $this, 'post_type_archive_link' ], 2, 10 );

        register_activation_hook( GSTEAM_PLUGIN_FILE, [ $this, 'plugin_activate' ] );
        add_action( 'admin_init', [ $this, 'maybe_redirect_to_welcome' ] );

    }

    function register_sub_menu() {
        add_submenu_page(
            'edit.php?post_type=gs_team', 'Taxonomies', 'Taxonomies', 'publish_pages', 'gs-team-shortcode#/taxonomies', array( plugin()->builder, 'view' )
        );
    }

    function post_type_archive_link( $link, $post_type ) {
        if ( $post_type === 'gs_team' && ! empty( $archive_page_slug = getoption('archive_page_slug') ) ) {
            $archive_page_slug = ltrim( $archive_page_slug, '/\\' );
            if ( esc_url_raw( $archive_page_slug ) === $archive_page_slug ) return $archive_page_slug;
            return home_url( sanitize_text_field( $archive_page_slug ) );
        }
        return $link;
    }

    function jetpack__featured_image_exclude_cpt( $excluded_post_types ) {
        return array_merge( $excluded_post_types, ['gs_team'] );
    }

    function disable_admin_notices() {
        global $parent_file;
        if ( $parent_file != 'edit.php?post_type=gs_team' ) return;
        remove_all_actions( 'network_admin_notices' );
        remove_all_actions( 'user_admin_notices' );
        remove_all_actions( 'admin_notices' );
        remove_all_actions( 'all_admin_notices' );

        // The review prompt is the one notice these screens keep.
        add_action( 'all_admin_notices', [ plugin()->review, 'render' ] );
    }

    public function change_image_box() {
        remove_meta_box('postimagediv', 'gs_team', 'side');
        add_meta_box('postimagediv', __('Team Member Image', 'gsteam'), 'post_thumbnail_meta_box', 'gs_team', 'side', 'low');
    }
    
    public function img_size_note( $content, $post_id = 0, $thumbnail_id = null ) {

        // Use the post id: the box is redrawn over AJAX after an image is set or removed.
        if ( 'gs_team' !== get_post_type( $post_id ) ) return $content;

        $min_size = 400;
        $size     = sprintf( '<strong>%1$d&nbsp;&times;&nbsp;%1$d&nbsp;px</strong>', $min_size );

        // No image yet: show the guideline.
        if ( (int) $thumbnail_id <= 0 ) {
            return $content . $this->img_note( sprintf(
                /* translators: %s: minimum photo size, e.g. 400 × 400 px */
                esc_html__( 'Use a square photo, at least %s, so it stays sharp and lines up with other members on every screen.', 'gsteam' ),
                $size
            ) );
        }

        $meta   = wp_get_attachment_metadata( $thumbnail_id );
        $width  = is_array( $meta ) && ! empty( $meta['width'] ) ? (int) $meta['width'] : 0;
        $height = is_array( $meta ) && ! empty( $meta['height'] ) ? (int) $meta['height'] : 0;

        // Size unknown (e.g. SVG), or the image fits: nothing to say.
        if ( ! $width || ! $height ) return $content;

        $is_square = abs( $width - $height ) <= max( $width, $height ) * 0.05;

        if ( $is_square && min( $width, $height ) >= $min_size ) return $content;

        return $content . $this->img_note( sprintf(
            /* translators: 1: current image size, e.g. 1536 × 1024 px, 2: recommended size, e.g. 400 × 400 px */
            esc_html__( 'This image is %1$s. A square photo of at least %2$s looks best and lines up with other members.', 'gsteam' ),
            sprintf( '<strong>%d&nbsp;&times;&nbsp;%d&nbsp;px</strong>', $width, $height ),
            $size
        ), 'warning' );
    }

    private function img_note( $text, $type = 'info' ) {

        $icon = 'warning' === $type ? 'dashicons-warning' : 'dashicons-info-outline';

        return sprintf(
            '<p class="gsteam-img-note gsteam-img-note--%s"><span class="dashicons %s" aria-hidden="true"></span><span>%s</span></p>',
            esc_attr( $type ),
            esc_attr( $icon ),
            $text
        );
    }

    public function display_acf_fields() {
        include Template_Loader::locate_template('partials/gs-team-layout-acf-fields.php');
    }
    
    public function load_acf_fields($show = 'off', $position = 'after_skills') {
    
        if ($show != 'on') return;
    
        switch ($position) {
    
            case 'after_meta_details':
                $action = 'gs_team_after_member_details_popup';
                break;
    
            case 'after_description':
                $action = 'gs_team_after_member_details';
                break;
    
            default:
                $action = 'gs_team_after_member_skills';
        }
    
        add_action($action, [ $this, 'display_acf_fields' ]);
    }
    
    public function single_template($single_team_template) {
        global $post;

        if ($post->post_type == 'gs_team') {
            $show_acf_fields         = getoption('show_acf_fields', 'off');
            $acf_fields_position     = getoption('acf_fields_position', 'after_skills');
            $this->load_acf_fields($show_acf_fields, $acf_fields_position);
            $single_team_template = Template_Loader::locate_template('gs-team-template-single.php');
        }

        return $single_team_template;
    }
    
    public function archive_template($archive_template) {

        if (is_post_type_archive('gs_team')) {
            $archive_template = Template_Loader::locate_template('gs-team-template-archive.php');
        }

        if (is_tax(['gs_team_group', 'gs_team_tag', 'gs_team_gender', 'gs_team_location', 'gs_team_language', 'gs_team_specialty'])) {
            $archive_template = Template_Loader::locate_template('gs-team-template-archive.php');
        }

        return $archive_template;
    }
    
    public function pro_link($gsTeam_links) {
        $gsTeam_links[] = '<a href="https://www.gsplugins.com/wordpress-plugins/" target="_blank">GS Plugins</a>';
        return $gsTeam_links;
    }
    
    public function plugin_update_version() {
    
        $old_version = get_option('gs_team_plugin_version');
    
        if (GSTEAM_VERSION === $old_version) return;
    
        update_option('gs_team_plugin_version', GSTEAM_VERSION);

        if ( ! empty($old_version) ) {
            plugin()->builder->maybe_upgrade_data($old_version);
        }
    
        GS_Team_Asset_Generator::getInstance()->assets_purge_all();
    }
    
    // Plugin On Activation
    public function plugin_activate() {
        update_option( 'gsteam_activation_redirect', 1 );
        plugin()->cpt->register();
        flush_rewrite_rules();
        GS_Team_Asset_Generator::getInstance()->assets_purge_all();
    }    
    
    /**
     * Open the Welcome page once, right after the plugin is activated. While Freemius
     * still needs the opt-in answer it shows that screen first, then sends people to
     * the Welcome page itself.
     */
    public function maybe_redirect_to_welcome() {

        if ( ! get_option( 'gsteam_activation_redirect' ) ) return;

        delete_option( 'gsteam_activation_redirect' );

        if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) ) return;
        if ( ! current_user_can( 'publish_pages' ) || gtm_fs()->is_activation_mode() ) return;

        wp_safe_redirect( Welcome::get_page_url() );
        exit;
    }

    // Plugin On Loaded
    public function plugin_loaded() {
        Builder::maybe_create_shortcodes_table();
    }    
    
    // Reset Permalinks
    public function GS_flush_rewrite_rules() {
        if (!get_option('GS_Team_plugin_permalinks_flushed')) {
            flush_rewrite_rules();
            update_option('GS_Team_plugin_permalinks_flushed', 1);
        }
    }
    
    // Excerpt Length
    public function excerpt_length($length) {
    
        global $post;
        if ( empty( $post ) || ! isset( $post->post_type ) ) {
            return $length;
        }

        if ( $post->post_type == 'gs_team' ) {
            $length = 150;
        }

        return $length;
    }
    
    // Load translations
    public function i18n() {
        load_plugin_textdomain('gsteam', false, dirname(plugin_basename(GSTEAM_PLUGIN_FILE)) . '/languages');
    }
}
