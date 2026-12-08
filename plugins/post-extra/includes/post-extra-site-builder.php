<?php // Main Theme Builder Class
class PXTR_SITE_BUILDER {

    private static $instance = null;
	public static function instance() {
		if ( is_null( self::$instance) ){
			self::$instance = new self();
		}
		return self::$instance;
	}

    private function __construct() {

        // $this->includes();
        
        // Initialize the post type.
        add_action('init', [ $this,'pxtr_post_type' ]);

        add_action('add_meta_boxes', [ $this,'pxtr_header_footer_meta_box' ]);

        add_action('save_post', [ $this,'pxtr_guten_builder_meta_cb_save']);

        add_action('admin_print_styles', [ $this,'pxtr_main_plug_styles' ]);

        add_action('admin_enqueue_scripts', [ $this,'pxtr_main_plug_enqueue_script' ], 999);

        //Setup Gutenberg Site builder
        add_filter('template_include', [ $this, 'pxtr_replace_page' ] );

        add_filter('template_include', [ $this, 'show_full_page' ], 9999);

        add_action('wp', [ $this, 'checkfor_template' ], 999);
        add_action('add_meta_boxes', [ $this, 'init_metabox_callback' ]);
        add_action('save_post', [ $this, 'metabox_save_data' ]);
        add_action('wp_ajax_pxtr_pt_input', [ $this,'pxtr_pt_input']);
        
        
        add_action('rest_api_init', [$this, 'add_custom_meta_to_pxtr_site_builder_api']);
        add_action('current_screen', [$this, 'redirect_specific_admin_page']);
        add_action('admin_bar_menu', [$this, 'add_custom_admin_bar_menu'], 999);

	}

    function add_custom_admin_bar_menu($wp_admin_bar) {
        if (!is_user_logged_in()) {
            return;
        }
        if(is_admin()){
            return;
        }
    
        $head_template_id = $this->head_template_id();
        $foot_template_id = $this->foot_template_id();
        $full_page_template_id = $this->full_page_template_id();
        $front_page = get_option( 'show_on_front' );
        
        if ($full_page_template_id) {
            $args = array(
                'id'    => 'custom_page_builder_menu',
                'title' => 'Edit Page',
                'href'  => get_edit_post_link($full_page_template_id),
                'meta'  => array('class' => 'page-builder-menu-class'),
            );
            $wp_admin_bar->add_node($args);
        } elseif ( $front_page === 'page' && !($full_page_template_id) ) {
            $front_page_id = get_option( 'page_on_front' );
            $args = array(
                'id'    => 'custom_page_builder_menu',
                'title' => 'Edit Page',
                'href'  => get_edit_post_link( $front_page_id ),
                'meta'  => array('class' => 'page-builder-menu-class'),
            );
            $wp_admin_bar->add_node($args);
        }else{
            $args = array(
                'id'    => 'custom_page_builder_menu', 
                'title' => 'Page Builder',
                'href'  => admin_url('admin.php?page=pxtr-admin&tab=site-builder'),
                'meta'  => array('class' => 'page-builder-menu-class'),
            );
            $wp_admin_bar->add_node($args);
            
        }
    
        if ($head_template_id) {
            $wp_admin_bar->add_node(array(
                'id'     => 'edit_header_template',
                'title'  => 'Edit Header',
                'href'   => get_edit_post_link($head_template_id), 
                'parent' => 'custom_page_builder_menu',
            ));
        }
    
        if ($foot_template_id) {
            $wp_admin_bar->add_node(array(
                'id'     => 'edit_footer_template',
                'title'  => 'Edit Footer',
                'href'   => get_edit_post_link($foot_template_id),
                'parent' => 'custom_page_builder_menu',
            ));
        }
    }
    
    function redirect_specific_admin_page() {
        $current_screen = get_current_screen();
        if ($current_screen && $current_screen->id === 'edit-pxtr_site_builder') { 
            wp_redirect(admin_url('admin.php?page=pxtr-admin')); 
            exit;
        }
    }
    

    function add_custom_meta_to_pxtr_site_builder_api() {
        register_rest_field('pxtr_site_builder', 'meta', array(
            'get_callback' => function ($object) {
                return [
                    'pxtr_demo_post_id'	        => get_post_meta($object['id'], 'pxtr_demo_post_id', true),
                ];
            },
            'schema' => null,
        ));
    }

    public function pxtr_replace_page($template) {
        $page_id = $this->full_page_template_id();
		if ( !($page_id) && is_singular() && !(is_home() || is_front_page()) ) {
            
            $head_template_id = $this->head_template_id();
            $foot_template_id = $this->foot_template_id();
            if ( wp_is_block_theme() ) {
                ?><!DOCTYPE html>
                <html <?php language_attributes(); ?>>
                <head>
                    <meta charset="<?php bloginfo( 'charset' ); ?>" />
                    <?php wp_head(); 
                    wp_enqueue_style( 'wp-block-library' ); ?>
                </head>
                <body <?php body_class(); ?>>
                <?php wp_body_open();
            
                if( !$head_template_id ) {
                    ob_start();
                    block_template_part('header');
                    $header = ob_get_clean();
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
                    echo '<header class="wp-block-template-part">'. $header .'</header>';
                }
            } else {
                get_header();
            }
            
            echo '<div class="pxtr_site_builder-container1 is-layout-constrained" >';
                
                while ( have_posts() ) : the_post();
                    the_content();
                    if ( comments_open() || get_comments_number() ) {
                        comments_template();
                    }
                endwhile;
            
            echo '</div>';
            
            if ( wp_is_block_theme() ) {
                if ( !$foot_template_id ) {
                    ob_start();
                    block_template_part('footer');
                    $footer = ob_get_clean();
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
                    echo '<footer class="wp-block-template-part">'. $footer .'</footer>';
                }
                wp_head();
                wp_footer();
                ?>
                </body>
                </html>
                <?php
            } else {
                get_footer();
            }
            
		}else{
            return $template;
        }
    }

    public function checkfor_template() {
       
        if ( wp_is_block_theme() ) {
            add_action('wp_head', array($this, 'show_guten_header'));
            add_action('wp_footer', array($this, 'show_guten_footer'));
        } else {
            add_action('get_header', array($this, 'show_guten_header'));
            add_action('get_footer', array($this, 'show_guten_footer'));
        }  
    }

    function pxtr_post_type(){
        $labels = array(
            'name'                      => esc_html__( 'Post Extra Builder','post-extra' ),
            'singular_name'             => esc_html__( 'item', 'post-extra' ),
            'menu_name'                 => esc_html__( 'Post Extra Builder', 'post-extra' ),
            'name_admin_bar'            => esc_html__( 'Post Extra Builder item', 'post-extra' ),
            'parent_item_colon'         => esc_html__( 'Parent Item', 'post-extra' ),
            'all_items'                 => esc_html__( 'All Items', 'post-extra' ),
            'view_item'                 => esc_html__( 'View Item', 'post-extra' ),
            'add_new_item'              => esc_html__( 'Add New Item', 'post-extra' ),
            'add_new'                   => esc_html__( 'Add New', 'post-extra' ),
            'edit_item'                 => esc_html__( 'Edit Template', 'post-extra' ),
            'update_item'               => esc_html__( 'Update Item', 'post-extra' ),
            'search_items'              => esc_html__( 'Search Item', 'post-extra' ),
            'not_found'                 => esc_html__( 'Not Found', 'post-extra' ),
            'not_found_in_trash'        => esc_html__( 'Not found in Trash', 'post-extra' ),
        );
    
        $args = array(
            'label'                 => esc_html__( 'Post Extra Site Builder', 'post-extra' ),
            'description'           => esc_html__( 'Post Extra Site Builder', 'post-extra' ),
            'labels'                => $labels,
            'supports'              => array( 'title', 'editor', 'permalink' ),
            'hierarchical'          => false,
            'public'                => true,
            'show_ui'               => true,
            'show_in_menu'          => false,
            'show_in_nav_menus'     => false,
            'show_in_admin_bar'     => false,
            'show_in_rest'          => true,
            'has_archive'           => true,
            'menu_icon'             => 'dashicons-editor-kitchensink'
      
        );
    
        register_post_type('pxtr_site_builder', $args);

        register_post_meta('pxtr_site_builder', 'pxtr_demo_post_id', array(
            'type' => 'number',
            'single' => true,
            'show_in_rest' => true, // Ensure it's available in the REST API
        ));
    
    }

    function pxtr_header_footer_meta_box() {
        global $post;
        if ($post) {
    
            $template_type      = get_post_meta($post->ID, 'template_type', true); 
    
            if ($template_type == 'header' || $template_type == 'footer') {
                add_meta_box(
                    'pxtr-gutenberg-site-builder-metabox',
                    esc_html__( 'Post Extra Conditions', 'post-extra' ),
                    array($this, "pxtr_guten_builder_meta_cb"),
                    'pxtr_site_builder',
                    'side'
                );
            }
        }
    }

    function pxtr_guten_builder_meta_cb( $post ){
    
        $template_type      = get_post_meta($post->ID, 'template_type', true);    
        
        $current_template   = get_post_meta( $post->ID, 'pxtr_display_condition', true );
        
        $post_id            = get_post_meta( $post->ID, 'post_type_posts', true );
        
        $post_type          = get_post_meta( $post->ID, 'post_type_template', true );
        
        if(get_post_meta( $post->ID, 'pxtr_display_condition', true ) == ''){
            $current_template =  array('');
        }elseif(in_array( 'all', $current_template , true )){
            $current_template = array('','all');
        }else{
            $current_template = get_post_meta( $post->ID, 'pxtr_display_condition', true );
        }?>
            <div class="pxtr-template-conditions-container">
            
                <div class="pxtr-template-condition">
                    <div class="pxtr-template-condition-label">
                        <label><strong><?php esc_html_e( 'Display On ', 'post-extra' ) ?></strong></label>
                        <i class="bsf-target-rules-heading-help dashicons dashicons-editor-help"></i>
                    </div>
                    <div class="pxtr-template-condition-select">
                        <select name="pxtr_display_condition[]" id="pxtr-template-condition-select" multiple="multiple" >
                                <option style = "display:none;" value=""<?php selected( in_array( '', $current_template, true ) ); ?>></option>
                                <option value="all"       <?php selected( in_array( 'all', $current_template, true ) ); ?>><?php esc_html_e( 'Entire Site', 'post-extra' ) ?></option>
                                <option value="home"      <?php selected( in_array( 'Front Page', $current_template, true ) ); ?>><?php esc_html_e( 'Front Page', 'post-extra' ) ?></option>
                                <option value="archive"   <?php selected( in_array( 'archive', $current_template, true ) ); ?>><?php esc_html_e( 'Post Archive', 'post-extra' ) ?></option>
                                <option value="single_post"   <?php selected( in_array( 'single_post', $current_template, true ) ); ?>><?php esc_html_e( 'Single Post', 'post-extra' ) ?></option>
                        </select>
                    </div>
            
                </div>
                <div class="posttype_val">
                    <input type="hidden" name="post_type_posts" value="<?php echo esc_attr( $post_id ); ?>">
                    <input type="hidden" name="post_type_template" value="<?php echo esc_attr( $post_type ); ?>" class="post-type-template">
                </div>					
                <div class="display-on-post"></div>
            </div>
        <?php
    }

    function pxtr_guten_builder_meta_cb_save( $post_id ){

        if ( isset( $_REQUEST['pxtr_display_condition'] ) ) {
                $array = array_map( 'sanitize_text_field', wp_unslash( $_POST['pxtr_display_condition'] ) );
                update_post_meta( $post_id, 'pxtr_display_condition',  $array );
        }
        
        if ( isset( $_REQUEST['pxtr_template_type'] ) ) {
            update_post_meta( $post_id, 'template_type',  sanitize_text_field( $_POST[ 'pxtr_template_type' ] ) );
        }
        
        if ( isset( $_REQUEST['post_type_template'] ) ) {
            update_post_meta( $post_id, 'post_type_template',  sanitize_text_field( $_POST[ 'post_type_template' ] ) );
        }
        
        if ( isset( $_REQUEST['post_type_posts'] ) ) {
            update_post_meta( $post_id, 'post_type_posts',  sanitize_text_field( $_POST[ 'post_type_posts' ] ) );
        }
        
    }
    
    function pxtr_main_plug_styles() {
        wp_enqueue_style( 'meta-box-style',  PXTR_DIR_URL . "assets/css/meta-box.css", array(), PXTR_VERSION);
        wp_enqueue_style( 'select2-min-css', PXTR_DIR_URL . "assets/css/select2.min.css", array(), PXTR_VERSION);
    }
        
    function pxtr_main_plug_enqueue_script() {  
        wp_enqueue_script( 'pxtr-site-builder-js', PXTR_DIR_URL . 'assets/js/main.js',array( 'jquery', 'suggest' ), PXTR_VERSION , true );
    
        $localize = array(
            'url'   => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'pxtr_pt_nonce' ),
            'edit'  => admin_url( 'edit.php?post_type=pxtr_site_builder' ),
        );
    
        wp_localize_script(
            'pxtr-site-builder-js',
            'admin',
            $localize
        );
    
        wp_enqueue_script( 'select2-min-js', PXTR_DIR_URL . 'assets/js/select2.min.js',array( 'jquery'), PXTR_VERSION , true);
    }

    function show_full_page($template) {
        $page_id = $this->full_page_template_id();
        $head_template_id = $this->head_template_id();
        $foot_template_id = $this->foot_template_id();
        if ( $page_id) {
            if ( wp_is_block_theme() ) {
                ?><!DOCTYPE html>
                <html <?php language_attributes(); ?>>
                <head>
                    <meta charset="<?php bloginfo( 'charset' ); ?>" />
                    <?php wp_head();  ?>
                </head>
                <body <?php body_class(); ?>>
                <?php wp_body_open();
            
                if( !$head_template_id ) {
                    ob_start();
                    block_template_part('header');
                    $header = ob_get_clean();
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
                    echo '<header class="wp-block-template-part">'. $header .'</header>';
                }
            } else {
                get_header();
            }
            echo '<div class="pxtr_site_builder-container2 is-layout-constrained" >';
                
                if ($page_id) {
                    $this->get_template_content($page_id);
                } else {
                    while ( have_posts() ) : the_post();
                        the_content();
                        if ( comments_open() || get_comments_number() ) {
                            comments_template();
                        }
                    endwhile;
                }
            
            echo '</div>';
            
            if ( wp_is_block_theme() ) {
                if ( !$foot_template_id ) {
                    ob_start();
                    block_template_part('footer');
                    $footer = ob_get_clean();
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
                    echo '<footer class="wp-block-template-part">'. $footer .'</footer>';
                }
                wp_head();
                wp_footer();
                ?>
                </body>
                </html>
                <?php
            } else {
                get_footer();
            }
        }else{
            return $template;
        }
    }

    function init_metabox_callback() {
        
        // add_meta_box(
        //     'post-extra-builder-id',
        //     esc_html__('Post Extra Builder Settings', 'post-extra'), 
        //     array($this, 'container_width_callback'), 
        //     'pxtr_site_builder', 
        //     'side'
        // );
        
        // add_meta_box(
        //     'post-extra-demo-single-post-select',
        //     esc_html__('Demo Post Select', 'post-extra'), 
        //     array($this, 'demo_post_select_callback'), 
        //     'pxtr_site_builder', 
        //     'side'
        // );
    }

    function demo_post_select_callback($post) {
        $demo_post = get_post_meta($post->ID, 'pxtr_demo_post_id', true);
        $args = array(
            'post_type'      => 'post',  // Change to your custom post type if needed
            'posts_per_page' => -1,      // Get all posts
            'post_status' => 'publish',
        );
        
        $query = new WP_Query($args);
        
        // wp_nonce_field('pxtr_demo_post_id', 'pxtr_demo_post_id_nonce');

        if ($query->have_posts()) { ?>
            <div class="pxtr-demo-post-id-select">
                <select name="pxtr_demo_post_id" id="pxtr-demo-post-id-select" current_id="<?php echo esc_attr($post->ID); ?>" >
                    <?php 
                        while ($query->have_posts()) {
                            $query->the_post();
                            $post_id = get_the_ID();
                        
                            echo '<option value="' . esc_attr($post_id) . '" '.selected( $post_id, $demo_post, true ).'>' . esc_html(get_the_title()) . '</option>';
                        }
                    ?>
                </select>
            </div>
        <?php }
    }

    function container_width_callback($post) {
        // wp_nonce_field('container_meta_box', 'container_meta_box_nonce');
        $width = get_post_meta($post->ID, 'pxtr_template_container_width', true);
        ?>

        <p>
            <label><?php echo esc_html__('Container Width', 'post-extra'); ?></label>
            <input type="number" style="width:100%" name="container-width" value="<?php echo esc_attr($width ? $width : 1140); ?>"/>
        </p>
    <?php }
    
    function metabox_save_data($post_id) {
        // // Verify nonce
        // if (!isset($_POST['meta_box_nonce']) || !wp_verify_nonce($_POST['meta_box_nonce'], 'my_meta_box_nonce')) {
        //     return;
        // }
    
        // Check auto-save and permissions
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
    
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        if (isset($_POST['pxtr_demo_post_id'])) {
            update_post_meta($post_id, 'pxtr_demo_post_id', sanitize_text_field($_POST['pxtr_demo_post_id']));
        }

        if (isset($_POST['container-width'])) {
            update_post_meta($post_id, 'pxtr_template_container_width', sanitize_text_field($_POST['container-width']));
        }

    }
    

    function show_header() {
        $head_template_id = $this->head_template_id();
        
        if ( $head_template_id) {
    
            require plugin_dir_path( __FILE__ ) . 'builder/default/header.php';
            $template   = array();
            $template[] = 'header.php';
            remove_all_actions( 'wp_head' );
            ob_start();
            locate_template( $template, true );
            ob_get_clean();
        }
    }

    function show_guten_header() {
        $head_template_id = $this->head_template_id();
        if ( $head_template_id) {
            if ( !wp_is_block_theme() ) {
                require plugin_dir_path( __FILE__ ) . 'builder/default/gutenberg/header.php';
                $template   = array();
                $template[] = 'header.php';
                remove_all_actions( 'wp_head' );
                ob_start();
                locate_template( $template, true );
                ob_get_clean();
            }else{
                remove_action('wp_head', array($this, 'show_guten_header'));
            }
            ?> 
                <header id="pxtr-header-template" class="is-layout-constrained <?php echo esc_attr('pxtr_site_builderid-'.$head_template_id); ?>">
                    <?php echo $this->get_template_content($head_template_id);  //phpcs:ignore  ?> 
                </header> 
            <?php
        }
    }
        
    function show_footer() {  
        $foot_template_id = $this->foot_template_id();
        
        if ( $foot_template_id) {
    
            require plugin_dir_path( __FILE__ ) . 'builder/default/footer.php';
            $template   = array();
            $template[] = 'footer.php';
            remove_all_actions( 'wp_footer' );
            ob_start();
            locate_template( $template, true );
            ob_get_clean();
        }
    }
        
    function show_guten_footer() {  
        $foot_template_id = $this->foot_template_id();
        
        if ( $foot_template_id) {
            ?> 
                <footer id="pxtr-footer-template" class="is-layout-constrained <?php echo esc_attr('pxtr_site_builderid-'.$foot_template_id); ?>" role="contentinfo">
                    <?php echo $this->get_template_content($foot_template_id) //phpcs:ignore ?>
                </footer> 
            <?php
            if ( !wp_is_block_theme() ) {
    
                require plugin_dir_path( __FILE__ ) . 'builder/default/gutenberg/footer.php';
                $template   = array();
                $template[] = 'footer.php';
                remove_all_actions( 'wp_footer' );
                ob_start();
                locate_template( $template, true );
                ob_get_clean();
            }
        }
    }
    
    function pxtr_head_template() {
        global $post;
        
        if ( ! empty( $post ) ) {
            $id   = $post->ID;
            $post_type = get_post_type( $post->ID );
        }
    
        $path      = plugin_dir_path( __FILE__ ) . 'builder/content/content-header.php';
        $template_type = $this->template_type();
        
        if ( ! empty( $template_type ) ) {
            
            $header = $this->show_template( $template_type, 'header' );
            if ( ! $header ) {
                $header = $this->show_all('header');
            }
        }
    
        if ( is_singular() ) {
            $header = $this->present_single( $id, $post_type, 'header' );
    
            if ( ! $header ) {
                $header = $this->total_single( $id, $post_type, 'header' );
                if ( ! $header ) {
                    $header = $this->show_all('header');
                }
            }
        }

        if($header == false){
    
        }else{
            $this->generate( $header, $path );
        }
    }
        
    function pxtr_foot_template() {
        global $post;
        
        if ( ! empty( $post ) ) {
            $id        = $post->ID;
            $post_type = get_post_type( $post->ID );
        }
    
        $path      = plugin_dir_path( __FILE__ ) . 'builder/content/content-footer.php';
        $template_type = $this->template_type();
        
        if ( ! empty( $template_type ) ) {
            $footer = $this->show_template( $template_type, 'footer' );
            if ( ! $footer ) {
                $footer = $this->show_all( 'footer' );
            }
        }
    
        if ( is_singular() ) {
            $footer = $this->present_single( $id, $post_type, 'footer' );
            if ( ! $footer ) {
                $footer = $this->total_single( $id, $post_type, 'footer' );
                if ( ! $footer ) {
                    $footer = $this->show_all( 'footer' );
                }
            }
        }

        if($footer == false){
    
        }else{
            $this->generate( $footer, $path );
        }
    }
        
    function show_all( $type ) {
        $args = array(
            'post_type'           => 'pxtr_site_builder',
            'orderby'             => 'id',
            'order'               => 'DESC',
            'posts_per_page'      => 1,
            'ignore_sticky_posts' => 1,
            'meta_query'          => array( 
                array(
                    'key'     => 'template_type',
                    'compare' => 'LIKE',
                    'value'   => $type,
                ),
                array(
                    'key'     => 'pxtr_display_condition',
                    'compare' => 'LIKE',
                    'value'   => 'all',
                ),
            ),
        );
    
        $header = new \WP_Query( $args );
    
        if ( $header->have_posts() ) {
            return $header;
        } else {
            return false;
        }
    }
    
    function show_template( $template_type, $type ) {
        if ( empty( $template_type ) ) {
            return false;
        }
        $args   = array(
            'post_type'           => 'pxtr_site_builder',
            'orderby'             => 'id',
            'order'               => 'DESC',
            'posts_per_page'      => 1,
            'ignore_sticky_posts' => 1,
            'meta_query'          => array( 
                array(
                    'key'     => 'template_type',
                    'compare' => 'LIKE',
                    'value'   => $type,
                ),
                array(
                    'key'     => 'pxtr_display_condition',
                    'compare' => 'LIKE',
                    'value'   => $template_type,
                ),
            ),
        );
        $header = new \WP_Query( $args );
    
        if ( $header->have_posts() ) {
            return $header;
        } else {
            return false;
        }
    }
    
    
    function present_single( $id, $post_type, $type ) {
        if ( ! is_singular()  ) {
            return false;
        }
    
        $args = array(
            'post_type'           => 'pxtr_site_builder',
            'orderby'             => 'id',
            'order'               => 'DESC',
            'posts_per_page'      => -1,
            'ignore_sticky_posts' => 1,
            'meta_query'          => array(
                array(
                    'key'     => 'template_type',
                    'compare' => 'LIKE',
                    'value'   => $type,
                ),
                array(
                    'key'     => 'post_type_template',
                    'compare' => 'LIKE',
                    'value'   => $post_type,
                ),
            ),
        );
        $header = new \WP_Query( $args );
            
        if ( $header->have_posts() ) {
            
            $list_header = $header->posts;
            $current     = array();   
    
            foreach ( $list_header as $key => $post ) {
                
                $list_id = get_post_meta( $post->ID, 'post_type_posts', true );
                if ( ! empty( $list_id ) || 'all' != $list_id ) { 
                    $post_id = explode( ',', $list_id );
                    if ( in_array( $id, $post_id ) ) { 
                        $current[0] = $post;
                    }
                }
            }
            wp_reset_postdata();
    
            if ( empty( $current ) ) {
    
                return false;
            } else {
                $header->posts      = $current;
                $header->post_count = 1;
                return $header;
            }
        } else {
            return false;
        }
    }
        
        
    function total_single( $post_id, $post_type, $type) {
        if ( ! is_singular() ) {
            return false;
        }
        $args   = array(
            'post_type'           => 'pxtr_site_builder',
            'orderby'             => 'id',
            'order'               => 'DESC',
            'posts_per_page'      => 1,
            'ignore_sticky_posts' => 1,
            'meta_query'          => array(
                array(
                    'key'     => 'template_type',
                    'compare' => 'LIKE',
                    'value'   => $type,
                ),
                array(
                    'key'     => 'post_type_template',
                    'compare' => 'LIKE',
                    'value'   => $post_type,
                ),
                array(
                    'key'     => 'post_type_posts',
                    'compare' => 'LIKE',
                    'value'   => 'all',
                ),
            ),
        );
        $header = new \WP_Query( $args );
    
        if ( $header->have_posts() ) {
            return $header;
        } else {
            return false;
        }
    }       
    
    function template_type() {
        $template_type = '';

        if ( class_exists( 'woocommerce' ) ) {
            if ( is_home() || is_front_page() ) {
                $template_type = 'home';
            }elseif ( is_archive() && get_post_type() === 'post' ) {
                $template_type = 'archive';
            }elseif ( is_single() && is_singular('post') ) {
                $template_type = 'single_post';
            }elseif ( is_archive() && get_post_type() === 'product' && ! is_shop() ) {
                $template_type = 'wooarchive';
            }elseif ( is_product() && is_singular('product') ) {
                $template_type = 'current_product';
            }elseif ( is_search() ) {
                $template_type = 'search';
            }elseif ( is_404() ) {
                $template_type = 'not_found';
            }elseif ( is_shop() ) {
                $template_type = 'shop';
                
            }
        }else{
            if ( is_home() || is_front_page() ) {
                $template_type = 'home';
            }elseif ( is_single() && is_singular('post') ) {
                $template_type = 'single_post';
            }elseif ( is_archive() && get_post_type() === 'post' ) {
                $template_type = 'archive';
            }elseif ( is_search() ) {
                $template_type = 'search';
            }elseif ( is_404() ) {
                $template_type = 'not_found';
            }
        }
        return $template_type;
    }
    
    function generate( $content, $path ) {
        if ( $content->have_posts() ) {
            while ( $content->have_posts() ) {
                $content->the_post();
                load_template( $path );
            }
            wp_reset_postdata();
        }
    }

    function get_template_content($post_id) {
        $content_post = get_post($post_id);
        $content = $content_post->post_content;
        global $wp_embed;
        $content = $wp_embed->autoembed( $content );
        $content = do_blocks($content);
        $content = do_shortcode($content);
        $content = str_replace(']]>', ']]&gt;', $content);
        $content = preg_replace('%<p>&nbsp;\s*</p>%', '', $content);
        $content = preg_replace('/^(?:<br\s*\/?>\s*)+/', '', $content);
        echo  $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
    }

    function is_site_in_maintenance_mode(){
        if (file_exists(ABSPATH . '.maintenance')) {
            return false;
        }
    }

    function full_page_template_id() { 
        global $post;
        
        if ( ! empty( $post ) ) {
            $post_id   = $post->ID;
            $post_type = get_post_type( $post->ID );
        }else{
            $post_id   = NULL;
            $post_type = NULL;
        }
        $this->is_site_in_maintenance_mode();

        $template_type = $this->template_type();
        $id        = '';
    
        if ( $this->show_all('body') || $this->show_template( $template_type , 'body' ) || $this->total_single( $post_id, $post_type, 'body' ) || $this->present_single( $post_id, $post_type, 'body' ) ) {
            
            if ( $this->show_all('body') ) {
                $full_page = $this->show_all('body');
            }
    
            if ( $this->show_template( $template_type , 'body' ) ) {
                $full_page = $this->show_template( $template_type , 'body' );
            }
            if ( $this->total_single( $post_id, $post_type, 'body' ) ) {
                $full_page = $this->total_single( $post_id, $post_type, 'body' );
            }
            if ( $this->present_single( $post_id, $post_type, 'body' ) ) {
                $full_page = $this->present_single( $post_id, $post_type, 'body' );
            }
    
            while ( $full_page->have_posts() ) {
                $full_page->the_post();
                $id = get_the_ID();
            }
            wp_reset_postdata();
            return $id;
    
        } else {
            return false;
        }
    }
    
    function head_template_id() { 
        global $post;
        
        if ( ! empty( $post ) ) {
            $post_id   = $post->ID;
            $post_type = get_post_type( $post->ID );
        }else{
            $post_id   = NULL;
            $post_type = NULL;
        }
    
        $this->is_site_in_maintenance_mode();

        $template_type = $this->template_type();
        $id        = '';
    
        if ( $this->show_all('header') || $this->show_template( $template_type , 'header' ) || $this->total_single( $post_id, $post_type, 'header' ) || $this->present_single( $post_id, $post_type, 'header' ) ) {
            
            if ( $this->show_all('header') ) {
                $header = $this->show_all('header');
            }
    
            if ( $this->show_template( $template_type , 'header' ) ) {
                $header = $this->show_template( $template_type , 'header' );
            }
            if ( $this->total_single( $post_id, $post_type, 'header' ) ) {
                $header = $this->total_single( $post_id, $post_type, 'header' );
            }
            if ( $this->present_single( $post_id, $post_type, 'header' ) ) {
                $header = $this->present_single( $post_id, $post_type, 'header' );
            }
    
            while ( $header->have_posts() ) {
                $header->the_post();
                $id = get_the_ID();
            }
            wp_reset_postdata();
            return $id;
    
        } else {
            return false;
        }
    }
    
    function foot_template_id() {
        global $post;
    
        if ( ! empty( $post ) ) {
            $post_id   = $post->ID;
            $post_type = get_post_type( $post->ID );
        }else{
            $post_id   = NULL;
            $post_type = NULL;
        }
    
        $this->is_site_in_maintenance_mode();

        $template_type = $this->template_type();
        $id        = '';
    
        if ( $this->show_all( 'footer' ) || $this->show_template( $template_type, 'footer' ) || $this->total_single( $post_id, $post_type, 'footer' ) || $this->present_single( $post_id, $post_type, 'footer' ) ) {
            if ( $this->show_all( 'footer' ) ) {
                $header = $this->show_all( 'footer' );
            }
            if ( $this->show_template( $template_type, 'footer' ) ) {
                $header = $this->show_template( $template_type, 'footer' );
            }
            if ( $this->total_single( $post_id, $post_type, 'footer' ) ) {
                $header = $this->total_single( $post_id, $post_type, 'footer' );
            }
            if ( $this->present_single( $post_id, $post_type, 'footer' ) ) {
                $header = $this->present_single( $post_id, $post_type, 'footer' );
            }
    
            while ( $header->have_posts() ) {
                $header->the_post();
                $id = get_the_ID();
            }
            wp_reset_postdata();
    
            return $id;
    
        } else {
            return false;
        }
    }

    function pxtr_pt_input() {

        if ( isset($_POST) ) {
            $post_type = $_POST['post_type1'];
            $post_type =  implode(",",$post_type);
        }
            
        if ( 'all' !== $post_type && 'archive' !== $post_type && 'search' !== $post_type && 'home' !== $post_type && 'not_found' !== $post_type ) : ?>
    
        <input type="hidden" name="post_type_posts" value="all">
        <input type="hidden" name="post_type_template" value="<?php echo esc_attr( $post_type ); ?>" class="post-type-template">
    
        <?php endif;
            die();
    }          

    public function includes() { 
		require_once PXTR_DIR_PATH . 'inc/admin.php';
    } 
}