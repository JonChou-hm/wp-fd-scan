<?php // Admin Page
class PXTR_ADMIN {

    public function __construct() {

        // Remove all third party notices and enqueue style and script
        add_action('admin_enqueue_scripts', [$this, 'admin_script_n_style']);

        // Add admin page
        add_action('admin_menu', [$this, 'pxtr_admin_page']);

        add_action('wp_ajax_pxtr_create_temp_type', array($this, 'pxtr_create_temp_type'));

        add_action('wp_ajax_pxtr_actions', array($this, 'pxtr_actions'));

        add_action('admin_init', array($this, 'pxtr_save_block_dashboard_states'));

        add_action('wp_ajax_admin_install_plug', array($this, 'install_plug_ajax'));

    }

    public function get_blocks_by_category($category) {
      // Get all registered blocks
      $all_blocks = WP_Block_Type_Registry::get_instance()->get_all_registered();
  
      // Filter blocks by the specified category
      $filtered_blocks = array_filter($all_blocks, function($block) use ($category) {
          return isset($block->category) && $block->category === $category;
      });
  
      return $filtered_blocks;
    }

    function pxtr_save_block_dashboard_states() {
      if (
          isset($_POST['block_dashboard_nonce']) &&
          wp_verify_nonce($_POST['block_dashboard_nonce'], 'save_block_dashboard')
      ) {
          $block_states = isset($_POST['block_states']) ? $_POST['block_states'] : [];
          $pxtr_all_blocks_toggle = isset($_POST['pxtr_all_blocks_toggle']) ? $_POST['pxtr_all_blocks_toggle'] : true;
          $all_blocks = WP_Block_Type_Registry::get_instance()->get_all_registered();

          // Specify the target category (e.g., 'widgets', 'theme', etc.)
          $target_categories = array('post-extra', 'post-extra-single-post', 'post-extra-archive-post'); // Replace with the desired category slug

          // Sanitize and format the block states
          $formatted_states = [];
          foreach ($all_blocks as $block_name => $block) {
              // Check if the block belongs to the target category
              foreach ($target_categories as $target_category) {
                if (isset($block->category) && $block->category === $target_category) {
                    $formatted_states[$block_name] = isset($block_states[$block_name]);
                }
              }
          }

          // Save the states to the database
          update_option('block_states', $formatted_states);
          update_option('pxtr_all_blocks_toggle', $pxtr_all_blocks_toggle);

          // Add an admin notice
          add_action('admin_notices', function () {
              echo '<div class="updated"><p>Block states for the specified category saved successfully.</p></div>';
          });
      }
    }

    public function admin_script_n_style() {
      $screen = get_current_screen();
      $post_id = get_the_ID();
      wp_enqueue_script('post-extra-fiter-blocks', PXTR_DIR_URL . '/assets/js/filter-blocks.js', array('jquery', 'wp-api-fetch', 'wp-api-request', 'wp-components','wp-blocks'), PXTR_VERSION, array());
      wp_localize_script(
          'post-extra-fiter-blocks',
          'pxtr_editor', 
          array(
              'pxtr_blocks' => get_option('block_states', []),
              'ajax_url' => admin_url('admin-ajax.php'),
              'screenType' => get_current_screen(),
              'template' => get_post_meta($post_id, 'pxtr_display_condition', true),
          )
      );
      if (isset($screen->base) && $screen->base == 'toplevel_page_pxtr-admin') {
          remove_all_actions('admin_notices');
          wp_enqueue_script('post-extra-admin', PXTR_DIR_URL . '/assets/js/admin.js', array('jquery', 'wp-api-fetch', 'wp-api-request', 'wp-components','wp-blocks'), PXTR_VERSION, array());


          wp_localize_script(
              'post-extra-admin',
              'pxtr_admin', 
              array(
                  'ajax_url' => admin_url('admin-ajax.php'),
                  'nonce' => wp_create_nonce('pxtr_admin_nonce_check'),
                  'import_url' => admin_url('themes.php?page=pxtra-demo-import')
              )
          );

          wp_enqueue_style('pxtr-admin-styles', PXTR_DIR_URL . 'assets/css/admin.css', array(), PXTR_VERSION);

          // Add Gooogle Font
          wp_enqueue_style( 
              'admin-google-fonts', 
              'https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,100..1000;1,9..40,100..1000&display=swap',
              [], 
              PXTR_VERSION
          );

          add_filter('admin_footer_text', [$this, 'pxtr_admin_footer_text']);
      }
    }

    public function pxtr_admin_page() {
      $menu_icon = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMzQiIGhlaWdodD0iMzQiIHZpZXdCb3g9IjAgMCAzNCAzNCIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPGcgY2xpcC1wYXRoPSJ1cmwoI2NsaXAwXzI2MDZfMikiPgo8cmVjdCB3aWR0aD0iMTYiIGhlaWdodD0iMTYiIHJ4PSIyIiBmaWxsPSIjQTdBQUFEIi8+CjxyZWN0IHg9IjE4IiB5PSIxOCIgd2lkdGg9IjE2IiBoZWlnaHQ9IjE2IiByeD0iMiIgZmlsbD0iI0E3QUFBRCIvPgo8cGF0aCBkPSJNMTggLTcuNjI5MzllLTA2Vi03LjYyOTM5ZS0wNkMyMi40MTgzIC03LjYyOTM5ZS0wNiAyNiAzLjU4MTcxIDI2IDcuOTk5OTlWNy45OTk5OUMyNiAxMi40MTgzIDIyLjQxODMgMTYgMTggMTZWMTZWLTcuNjI5MzllLTA2WiIgZmlsbD0iI0E3QUFBRCIvPgo8cGF0aCBkPSJNMjYgLTcuNjI5MzllLTA2Vi03LjYyOTM5ZS0wNkMzMC40MTgzIC03LjYyOTM5ZS0wNiAzNCAzLjU4MTcxIDM0IDcuOTk5OTlWNy45OTk5OUMzNCAxMi40MTgzIDMwLjQxODMgMTYgMjYgMTZWMTZWLTcuNjI5MzllLTA2WiIgZmlsbD0iI0E3QUFBRCIvPgo8Y2lyY2xlIGN4PSI4IiBjeT0iMjYiIHI9IjgiIGZpbGw9IiNBN0FBQUQiLz4KPC9nPgo8ZGVmcz4KPGNsaXBQYXRoIGlkPSJjbGlwMF8yNjA2XzIiPgo8cmVjdCB3aWR0aD0iMzQiIGhlaWdodD0iMzQiIGZpbGw9IndoaXRlIi8+CjwvY2xpcFBhdGg+CjwvZGVmcz4KPC9zdmc+Cg==';
      add_menu_page(
        'Post Extra',
        'Post Extra',
        'manage_options',
        'pxtr-admin',
        array($this, 'pxtr_admin_page_content'),
        $menu_icon,
        20,
      );
    }

    function pxtr_admin_footer_text() {
        return 'Enjoyed <span class="pxtr-footer-thankyou"><strong>Post Extra</strong>? Please leave us a <a href="https://wordpress.org/plugins/post-extra/" target="_blank">★★★★★</a></span> rating. We really appreciate your support!';
    }


    function pxtr_all_blocks(){
  
      return array(
    
        "post-extra" => array(
          "block_cat" => "Post Extra Blocks",
          "blocks" => array(
            array( 'type' => 'pro', 'icon' => '/assets/img/icons/nav-menu.svg', 'name' => 'Nav Menu', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/nav-menu' ),

            array( 'type' => 'lite', 'icon' => '/assets/img/icons/blog-post-1.svg', 'name' => 'Post Blog 1', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-blog-1' ),

            array( 'type' => 'lite', 'icon' => '/assets/img/icons/blog-post-2.svg', 'name' => 'Post Blog 2', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-blog-2' ),

            array( 'type' => 'pro', 'icon' => '/assets/img/icons/blog-post-3.svg', 'name' => 'Post Blog 3', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-blog-3' ),

            array( 'type' => 'pro', 'icon' => '/assets/img/icons/blog-post-4.svg', 'name' => 'Post Blog 4', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-blog-4' ),

            array( 'type' => 'pro', 'icon' => '/assets/img/icons/blog-post-5.svg', 'name' => 'Post Blog 5', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-blog-5' ),

            array( 'type' => 'lite', 'icon' => '/assets/img/icons/post-list-1.svg', 'name' => 'Post List 1', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-list-1' ),

            array( 'type' => 'lite', 'icon' => '/assets/img/icons/post-list-2.svg', 'name' => 'Post List 2', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-list-2' ),

            array( 'type' => 'pro', 'icon' => '/assets/img/icons/post-list-3.svg', 'name' => 'Post List 3', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-list-3' ),

            array( 'type' => 'pro', 'icon' => '/assets/img/icons/slider.svg', 'name' => 'Post Slider', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-slider' ),

            array( 'type' => 'lite', 'icon' => '/assets/img/icons/post-grid-1.svg', 'name' => 'Post Grid 1', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-grid-1' ),

            array( 'type' => 'lite', 'icon' => '/assets/img/icons/post-grid-2.svg', 'name' => 'Post Grid 2', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-grid-2' ),

            array( 'type' => 'lite', 'icon' => '/assets/img/icons/ticker.svg', 'name' => 'News Ticker', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/news-ticker' ),

            array( 'type' => 'lite', 'icon' => '/assets/img/icons/section.svg', 'name' => 'Section', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/section' ),

            array( 'type' => 'lite', 'icon' => '/assets/img/icons/heading.svg', 'name' => 'Heading', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/heading' ),

            array( 'type' => 'lite', 'icon' => '/assets/img/icons/taxonomy.svg', 'name' => 'Taxonomy', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/taxonomy' ),

            array( 'type' => 'lite', 'icon' => '/assets/img/icons/image.svg', 'name' => 'Advanced Image', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/advanced-image' ),

            array( 'type' => 'pro', 'icon' => '/assets/img/icons/post-grid-carousel-1.svg', 'name' => 'Post Carousel 1', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-carousel-1' ),

            array( 'type' => 'pro', 'icon' => '/assets/img/icons/post-grid-carousel-2.svg', 'name' => 'Post Carousel 2', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-carousel-2' ),

            array( 'type' => 'lite', 'icon' => '/assets/img/icons/button.svg', 'name' => 'Creative Button', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/creative-button' ),

            array( 'type' => 'lite', 'icon' => '/assets/img/icons/paragraph.svg', 'name' => 'Advanced Paragraph', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/paragraph' ),

            array( 'type' => 'lite', 'icon' => '/assets/img/icons/social-icons.svg', 'name' => 'Social Icons', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/social-icons' ),

            array( 'type' => 'pro', 'icon' => '/assets/img/icons/advanced-search.svg', 'name' => 'Advanced Search', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/advanced-search' ),

            
            array( 'type' => 'pro', 'icon' => '/assets/img/icons/express-post.svg', 'name' => 'Express Post', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/express-post' ),

            array( 'type' => 'pro', 'icon' => '/assets/img/icons/featured-post.svg', 'name' => 'Featured Post', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/featured-post' ),

            array( 'type' => 'pro', 'icon' => '/assets/img/icons/post-accordian.svg', 'name' => 'Post Accordian', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-accordian' ),
            )
        ),
    
        "post-extra-single-post" => array(
          "block_cat" => "Single Post Blocks",
          "blocks" => array(

            array( 'type' => 'lite', 'icon' => '/assets/img/icons/post-title.svg', 'name' => 'Post Title', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-title' ),
            
            array( 'type' => 'lite', 'icon' => '/assets/img/icons/post-content.svg', 'name' => 'Post Content', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-content' ),
            
            array( 'type' => 'lite', 'icon' => '/assets/img/icons/post-featured-image.svg', 'name' => 'Post Featured Image', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-img' ),
            
            array( 'type' => 'lite', 'icon' => '/assets/img/icons/post-category.svg', 'name' => 'Post Categories', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-categories' ),
            
            array( 'type' => 'lite', 'icon' => '/assets/img/icons/advanced-post-meta.svg', 'name' => 'Advanced Post Meta', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-meta' ),
            
            array( 'type' => 'pro', 'icon' => '/assets/img/icons/post-tag.svg', 'name' => 'Post Tags', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-tags' ),
            
            array( 'type' => 'lite', 'icon' => '/assets/img/icons/social-share-icons.svg', 'name' => 'Post Social Share', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-social-share' ),
            
            array( 'type' => 'lite', 'icon' => '/assets/img/icons/post-next-prev-icon.svg', 'name' => 'Post Navigation', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-navigation' ),
            
            array( 'type' => 'lite', 'icon' => '/assets/img/icons/post-author-box.svg', 'name' => 'Post Author Box', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-author' ),
            
            array( 'type' => 'lite', 'icon' => '/assets/img/icons/post-comment.svg', 'name' => 'Post Comment', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/post-comment' ),
            
            array( 'type' => 'pro', 'icon' => '/assets/img/icons/post-grid-1.svg', 'name' => 'Related Post Grid 1', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/related-post-1' ),
            
          )
        ),
    
        "post-extra-archive-post" => array(
          "block_cat" => "Archive Post Blocks",
          "blocks" => array(
            array( 'type' => 'lite', 'icon' => '/assets/img/icons/archive-title.svg', 'name' => 'Archive Title', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/archive-title' ),
            
            array( 'type' => 'lite', 'icon' => '/assets/img/icons/post-grid-1.svg', 'name' => 'Archive Post Grid 1', 'doc' => 'https://docs.anantaddons.com/docs/getting-started-with-postextra-pro/', 'demo' => 'https://anantaddons.com/post-extra/blocks/' , 'block-slug' => 'post-extra/archive-post-grid-1' ),
            
          )
        ),
    
      );
    } 
    public function pxtr_admin_page_content() { 
        
        $pxtr_all_blocks = $this->pxtr_all_blocks();
        $category = 'post-extra';
        $pxtr_blocks = $this->get_blocks_by_category($category);
        // Query arguments
        $args = array(
            'post_type'      => 'pxtr_site_builder', // Specify the custom post type
            'posts_per_page' => -1,                // Get all posts
            'post_status'    => 'any',         // Only published posts
        );

        // The Query
        $query = new WP_Query($args); ?>

        <div class="page-content" style="max-width: 1300px;margin: auto;">
            <div class="tabbed">
                <input type="radio" id="tab1" name="css-tabs" <?php if( !isset($_GET['tab']) || isset($_GET['tab']) && $_GET['tab'] == 'welcome' ){ echo 'checked'; } ?> >
                <input type="radio" id="tab2" name="css-tabs" <?php if( isset($_GET['tab']) && $_GET['tab'] == 'blocks' ){ echo 'checked'; } ?> >
                <input type="radio" id="tab3" name="css-tabs" <?php if( isset($_GET['tab']) && $_GET['tab'] == 'site-builder' ){ echo 'checked'; } ?> >
                <input type="radio" id="tab4" name="css-tabs" <?php if( isset($_GET['tab']) && $_GET['tab'] == 'starter-sites' ){ echo 'checked'; } ?> >
                <input type="radio" id="tab5" name="css-tabs" <?php if( isset($_GET['tab']) && $_GET['tab'] == 'free-vs-pro' ){ echo 'checked'; } ?> >
                <div class="head-top-items">
                    <div class="head-item">
                        <a href="#" class="site-icon"><img src="<?php echo esc_url(PXTR_DIR_URL) . '/assets/img/logo.png'; ?>"
                                alt=""></a>
                        <ul class="tabs">
                            <li class="tab">
                              <label for="tab1">
                                <a  href="<?php echo esc_url( add_query_arg( [ 'tab'   => 'welcome'] ) ); ?>">
                                    Dashboard
                                </a>
                              </label>
                            </li>
                            <li class="tab">
                              <label for="tab2">
                                <a  href="<?php echo esc_url( add_query_arg( [ 'tab'   => 'blocks'] ) ); ?>">
                                  Blocks
                                </a>
                              </label>
                            </li>
                            <li class="tab">
                              <label for="tab3">
                                <a  href="<?php echo esc_url( add_query_arg( [ 'tab'   => 'site-builder'] ) ); ?>">
                                  Site Builder
                                </a>
                              </label>
                            </li>
                            <li class="tab">
                              <label for="tab4">
                                <a  href="<?php echo esc_url( add_query_arg( [ 'tab'   => 'starter-sites'] ) ); ?>">
                                  Starter Sites
                                </a>
                              </label>
                            </li>
                            <li class="tab">
                              <label for="tab5">
                                <a  href="<?php echo esc_url( add_query_arg( [ 'tab'   => 'free-vs-pro'] ) ); ?>">
                                  Free Vs Pro
                                </a>
                              </label>
                            </li>
                        </ul>
                    </div>
                    <div class="right-top-area">
                        <div class="version">
                            <span><?php echo esc_html(PXTR_VERSION); ?></span>
                        </div>
                        <div class="feature_pro">
                            <a href="https://anantaddons.com/post-extra/pricing/" target="_blank">
                                <span class="head-icon"><svg
                                        xmlns="http://www.w3.org/2000/svg" width="800px" height="800px" viewBox="0 0 24 24"
                                        fill="none" style="fill: #fff;">
                                        <path
                                            d="M19.6872 14.0931L19.8706 12.3884C19.9684 11.4789 20.033 10.8783 19.9823 10.4999L20 10.5C20.8284 10.5 21.5 9.82843 21.5 9C21.5 8.17157 20.8284 7.5 20 7.5C19.1716 7.5 18.5 8.17157 18.5 9C18.5 9.37466 18.6374 9.71724 18.8645 9.98013C18.5384 10.1814 18.1122 10.606 17.4705 11.2451L17.4705 11.2451C16.9762 11.7375 16.729 11.9837 16.4533 12.0219C16.3005 12.043 16.1449 12.0213 16.0038 11.9592C15.7492 11.847 15.5794 11.5427 15.2399 10.934L13.4505 7.7254C13.241 7.34987 13.0657 7.03557 12.9077 6.78265C13.556 6.45187 14 5.77778 14 5C14 3.89543 13.1046 3 12 3C10.8954 3 10 3.89543 10 5C10 5.77778 10.444 6.45187 11.0923 6.78265C10.9343 7.03559 10.759 7.34984 10.5495 7.7254L8.76006 10.934C8.42056 11.5427 8.25081 11.847 7.99621 11.9592C7.85514 12.0213 7.69947 12.043 7.5467 12.0219C7.27097 11.9837 7.02381 11.7375 6.5295 11.2451C5.88787 10.606 5.46156 10.1814 5.13553 9.98012C5.36264 9.71724 5.5 9.37466 5.5 9C5.5 8.17157 4.82843 7.5 4 7.5C3.17157 7.5 2.5 8.17157 2.5 9C2.5 9.82843 3.17157 10.5 4 10.5L4.01771 10.4999C3.96702 10.8783 4.03162 11.4789 4.12945 12.3884L4.3128 14.0931C4.41458 15.0393 4.49921 15.9396 4.60287 16.75H19.3971C19.5008 15.9396 19.5854 15.0393 19.6872 14.0931Z"
                                            fill="#1C274C" style="&#10;    fill: #fff;&#10;" />
                                        <path
                                            d="M10.9121 21H13.0879C15.9239 21 17.3418 21 18.2879 20.1532C18.7009 19.7835 18.9623 19.1172 19.151 18.25H4.84896C5.03765 19.1172 5.29913 19.7835 5.71208 20.1532C6.65817 21 8.07613 21 10.9121 21Z"
                                            fill="#1C274C" style="&#10;    fill: #fff;&#10;" />
                                    </svg>
                                </span>Upgrade To Pro
                            </a>
                        </div>
                    </div>
                </div>
                <div class="pxtr-main-area">
                    <div class="tab-contents">
                        <div class="tab-content pxtr-welcome">
                            <div class="pxtr-getstart d-grid column4 gap-30">
                                <!--  -->
                                <div class="pxtr-getstart-inner col-span-3">
                                    <div class="pxtr-wrapper first d-grid column2 col-span-3 mb-30 gap-30">
                                        <div class="pxtr-getstart-content">
                                                <p class="pxtr-content-subtitle">Welcome To</p>
                                                <h3 class="pxtr-content-title">Post Extra</h3>
                                                <p class="pxtr-content-description">Discover limitless possibilities with Post Extra — the ultimate plugin for enhancing Gutenberg and Full Site Editing.  Use dynamic blocks like Post Grids, Lists, and Sliders to build stunning News, Magazine, and Blog websites effortlessly. Built for speed, flexibility, and Full Site Editing compatibility — everything you need to create extraordinary websites with ease.</p>
                                                <a href="https://anantaddons.com/post-extra/" class="pxtr-content-btn">Explore More</a>
                                        </div>
                                        <div class="pxtr-getstart-image">
                                                <img src=<?php echo esc_url(PXTR_DIR_URL) .'/assets/img/pxtr-dashboard.jpg'; ?>>
                                        </div>
                                    </div>
                                    <div class="pxtr-wrapper second">
                                        <img src=<?php echo esc_url(PXTR_DIR_URL) .'/assets/img/pxtr-banner.jpg'; ?> alt="">    
                                    </div>
                                </div>
                                <div class="pxtr-right-area d-grid align-start">
                                    <div class="pxtr-right-box">
                                        <h3 class="pxtr-right-area-title"><div class="pxtr-right-icon">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="800px" height="800px" viewBox="0 0 24 24" fill="none">
                                        <path d="M9.15316 5.40838C10.4198 3.13613 11.0531 2 12 2C12.9469 2 13.5802 3.13612 14.8468 5.40837L15.1745 5.99623C15.5345 6.64193 15.7144 6.96479 15.9951 7.17781C16.2757 7.39083 16.6251 7.4699 17.3241 7.62805L17.9605 7.77203C20.4201 8.32856 21.65 8.60682 21.9426 9.54773C22.2352 10.4886 21.3968 11.4691 19.7199 13.4299L19.2861 13.9372C18.8096 14.4944 18.5713 14.773 18.4641 15.1177C18.357 15.4624 18.393 15.8341 18.465 16.5776L18.5306 17.2544C18.7841 19.8706 18.9109 21.1787 18.1449 21.7602C17.3788 22.3417 16.2273 21.8115 13.9243 20.7512L13.3285 20.4768C12.6741 20.1755 12.3469 20.0248 12 20.0248C11.6531 20.0248 11.3259 20.1755 10.6715 20.4768L10.0757 20.7512C7.77268 21.8115 6.62118 22.3417 5.85515 21.7602C5.08912 21.1787 5.21588 19.8706 5.4694 17.2544L5.53498 16.5776C5.60703 15.8341 5.64305 15.4624 5.53586 15.1177C5.42868 14.773 5.19043 14.4944 4.71392 13.9372L4.2801 13.4299C2.60325 11.4691 1.76482 10.4886 2.05742 9.54773C2.35002 8.60682 3.57986 8.32856 6.03954 7.77203L6.67589 7.62805C7.37485 7.4699 7.72433 7.39083 8.00494 7.17781C8.28555 6.96479 8.46553 6.64194 8.82547 5.99623L9.15316 5.40838Z" fill="#1C274C"/></svg>
                                        </div> Share your experience!</h3>
                                        <p class="pxtr-right-area-desc">Your feedback about our widget means the world to us!</p>
                                        <a href="https://wordpress.org/support/plugin/post-extra/reviews/" target="_blank" class="pxtr-btn-link">Rate Us <span class="pxtr-icon-btn"><svg xmlns="http://www.w3.org/2000/svg" width="800px" height="800px" viewBox="0 0 24 24" fill="none">
                                            <path d="M6 12H18M18 12L13 7M18 12L13 17" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            </svg>
                                            </span></a>
                                    </div>
                                    <div class="pxtr-right-box">                                        
                                        <h3 class="pxtr-right-area-title"><div class="pxtr-right-icon">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="800px" height="800px" viewBox="0 0 24 24" fill="none">
                                        <path d="M16.5189 16.5013C16.6939 16.3648 16.8526 16.2061 17.1701 15.8886L21.1275 11.9312C21.2231 11.8356 21.1793 11.6708 21.0515 11.6264C20.5844 11.4644 19.9767 11.1601 19.4083 10.5917C18.8399 10.0233 18.5356 9.41561 18.3736 8.94849C18.3292 8.82066 18.1644 8.77687 18.0688 8.87254L14.1114 12.8299C13.7939 13.1474 13.6352 13.3061 13.4987 13.4811C13.3377 13.6876 13.1996 13.9109 13.087 14.1473C12.9915 14.3476 12.9205 14.5606 12.7786 14.9865L12.5951 15.5368L12.3034 16.4118L12.0299 17.2323C11.9601 17.4419 12.0146 17.6729 12.1708 17.8292C12.3271 17.9854 12.5581 18.0399 12.7677 17.9701L13.5882 17.6966L14.4632 17.4049L15.0135 17.2214L15.0136 17.2214C15.4394 17.0795 15.6524 17.0085 15.8527 16.913C16.0891 16.8004 16.3124 16.6623 16.5189 16.5013Z" fill="#1C274C"/>
                                        <path d="M22.3665 10.6922C23.2112 9.84754 23.2112 8.47812 22.3665 7.63348C21.5219 6.78884 20.1525 6.78884 19.3078 7.63348L19.1806 7.76071C19.0578 7.88348 19.0022 8.05496 19.0329 8.22586C19.0522 8.33336 19.0879 8.49053 19.153 8.67807C19.2831 9.05314 19.5288 9.54549 19.9917 10.0083C20.4545 10.4712 20.9469 10.7169 21.3219 10.847C21.5095 10.9121 21.6666 10.9478 21.7741 10.9671C21.945 10.9978 22.1165 10.9422 22.2393 10.8194L22.3665 10.6922Z" fill="#1C274C"/>
                                        <path fill-rule="evenodd" clip-rule="evenodd" d="M4.17157 3.17157C3 4.34315 3 6.22876 3 10V14C3 17.7712 3 19.6569 4.17157 20.8284C5.34315 22 7.22876 22 11 22H13C16.7712 22 18.6569 22 19.8284 20.8284C20.9812 19.6756 20.9997 17.8316 21 14.1801L18.1817 16.9984C17.9119 17.2683 17.691 17.4894 17.4415 17.6841C17.1491 17.9121 16.8328 18.1076 16.4981 18.2671C16.2124 18.4032 15.9159 18.502 15.5538 18.6225L13.2421 19.3931C12.4935 19.6426 11.6682 19.4478 11.1102 18.8898C10.5523 18.3318 10.3574 17.5065 10.607 16.7579L10.8805 15.9375L11.3556 14.5121L11.3775 14.4463C11.4981 14.0842 11.5968 13.7876 11.7329 13.5019C11.8924 13.1672 12.0879 12.8509 12.316 12.5586C12.5106 12.309 12.7317 12.0881 13.0017 11.8183L17.0081 7.81188L18.12 6.70004L18.2472 6.57282C18.9626 5.85741 19.9003 5.49981 20.838 5.5C20.6867 4.46945 20.3941 3.73727 19.8284 3.17157C18.6569 2 16.7712 2 13 2H11C7.22876 2 5.34315 2 4.17157 3.17157ZM7.25 9C7.25 8.58579 7.58579 8.25 8 8.25H14.5C14.9142 8.25 15.25 8.58579 15.25 9C15.25 9.41421 14.9142 9.75 14.5 9.75H8C7.58579 9.75 7.25 9.41421 7.25 9ZM7.25 13C7.25 12.5858 7.58579 12.25 8 12.25H10.5C10.9142 12.25 11.25 12.5858 11.25 13C11.25 13.4142 10.9142 13.75 10.5 13.75H8C7.58579 13.75 7.25 13.4142 7.25 13ZM7.25 17C7.25 16.5858 7.58579 16.25 8 16.25H9.5C9.91421 16.25 10.25 16.5858 10.25 17C10.25 17.4142 9.91421 17.75 9.5 17.75H8C7.58579 17.75 7.25 17.4142 7.25 17Z" fill="#1C274C"/>
                                        </svg>
                                        </div> Discover the Features</h3>
                                        <p class="pxtr-right-area-desc">Struggling to figure it out? Let our detailed guides be your ultimate problem-solver!</p>
                                        <a href="https://anantaddons.com/post-extra/" target="_blank" class="pxtr-btn-link">Explore Now <span class="pxtr-icon-btn"><svg xmlns="http://www.w3.org/2000/svg" width="800px" height="800px" viewBox="0 0 24 24" fill="none">
                                            <path d="M6 12H18M18 12L13 7M18 12L13 17" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            </svg>
                                            </span></a>
                                    </div>
                                    <div class="pxtr-right-box">                                        
                                        <h3 class="pxtr-right-area-title"><div class="pxtr-right-icon">
                                        <svg viewBox="0 0 32 32" version="1.1"><g id="Page-1" stroke="none" stroke-width="1" fill="none" fill-rule="evenodd" sketch:type="MSPage"><g id="Icon-Set-Filled" sketch:type="MSLayerGroup" transform="translate(-466.000000, -517.000000)" fill="#000000"><path d="M495.938,531.521 C495.966,531.183 496,530.846 496,530.5 C496,523.044 489.732,517 482,517 C474.268,517 468,523.044 468,530.5 C468,530.846 468.034,531.183 468.063,531.521 C466.838,532.205 466,533.498 466,535 L466,541 C466,543.209 467.791,545 470,545 L474,545 C476.125,544.905 478,543.148 478,541 L478,535 C478,532.791 476.209,531 474,531 L470,531 C470,524.01 475.373,519 482,519 C488.628,519 494.043,523.967 494,531 C493.999,531.17 490,531 490,531 C487.791,531 486,532.791 486,535 L486,541 C486,543.148 487.875,544.905 490,545 L492,545 L492,548 C492,548.553 492.447,549 493,549 C493.553,549 494,548.553 494,548 L494,545 C496.209,545 498,543.209 498,541 L498,535 C498,533.498 497.162,532.205 495.938,531.521" id="headphone" sketch:type="MSShapeGroup"></path></g></g></svg>
                                        </div> We’re Here to Help</h3>
                                        <p class="pxtr-right-area-desc">Need help or have feedback? Join our Support Forum for quick answers and friendly advice!</p>
                                        <a href="https://wordpress.org/support/plugin/post-extra/" target="_blank" class="pxtr-btn-link">Ask for Help <span class="pxtr-icon-btn"><svg xmlns="http://www.w3.org/2000/svg" width="800px" height="800px" viewBox="0 0 24 24" fill="none">
                                            <path d="M6 12H18M18 12L13 7M18 12L13 17" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            </svg>
                                            </span></a>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="tab-content pxtr-block-switches">
                          
                          <form id="block-dashboard-form" method="post">
                              <?php
                              wp_nonce_field('save_block_dashboard', 'block_dashboard_nonce');
                              $all_blocks_toggle = sanitize_text_field(get_option('pxtr_all_blocks_toggle', true));
                              $saved_states = get_option('block_states', []);  ?>
                              
                              <div class="pxtr-admin-filter-nav">
                                  <div class="search-wrapper d-flex align-center justify-between">
                                    <div class="search-bar">
                                      <input type="text" class="search" placeholder="Search..">
                                      <a href="#"><span class="dashicons dashicons-search"></span></a>
                                    </div>
                                    <fieldset class="slide-btn">
                                      <input type="radio" id="radio-1" name="pxtr_all_blocks_toggle" <?php checked($all_blocks_toggle, 1); ?> value="1">
                                      <label class="tab active" for="radio-1"><?php esc_html_e('Activate All', 'post-extra' ); ?></label>
                                      <input type="radio" id="radio-2" name="pxtr_all_blocks_toggle" <?php checked($all_blocks_toggle, 0); ?> value="0">
                                      <label class="tab" for="radio-2"><?php esc_html_e('Deactivate All', 'post-extra' ); ?></label>
                                      <span class="glider"></span>
                                    </fieldset>
                                  </div>
                              </div> <?php 
                              foreach($pxtr_all_blocks as $cats){ ?>
                                <div class="heading">
                                  <h3 class="tittle"><?php echo esc_html($cats['block_cat']); ?> </h3>
                                </div>

                                <div class="d-grid column3 gap-30">
                                  <?php foreach ($cats['blocks'] as $block) { 
                                    
                                    $enabled = isset($saved_states[$block['block-slug']]) ? $saved_states[$block['block-slug']] : true; // Default to enabled
                                    if($block['type'] == 'lite') { ?>
                                      
                                        <div class="pxtr-admin-widget free d-flex align-center justify-between" data-item="free">
                                          <div class="pxtr-admin-wid-tittle-area pxtr-admin-f-center d-flex align-center gap-10">
                                              <div class="pxtr-admin-wid-title-icon pxtr-admin-f-center">
                                                <img src=<?php echo esc_url(PXTR_DIR_URL) . esc_url($block['icon']); ?>>
                                              </div>
                                              <h5 class="tittle"><a href="<?php echo esc_url( $block['demo']); ?>" target="_blank"><?php echo esc_html( $block['name']); ?></a></h5>
                                          </div>
                                          <div class="pxtr-admin-wid-btn-area pxtr-admin-f-center d-flex align-center gap-10">
                                              <a href="<?php echo esc_url( $block['doc']); ?>" target="_blank" class="doc"><svg xmlns="http://www.w3.org/2000/svg" width="20px" height="20px" viewBox="0 0 24 24" fill="none" style=""><path d="M9 17H15M9 13H15M9 9H10M13 3H8.2C7.0799 3 6.51984 3 6.09202 3.21799C5.71569 3.40973 5.40973 3.71569 5.21799 4.09202C5 4.51984 5 5.0799 5 6.2V17.8C5 18.9201 5 19.4802 5.21799 19.908C5.40973 20.2843 5.71569 20.5903 6.09202 20.782C6.51984 21 7.0799 21 8.2 21H15.8C16.9201 21 17.4802 21 17.908 20.782C18.2843 20.5903 18.5903 20.2843 18.782 19.908C19 19.4802 19 18.9201 19 17.8V9M13 3L19 9M13 3V7.4C13 7.96005 13 8.24008 13.109 8.45399C13.2049 8.64215 13.3578 8.79513 13.546 8.89101C13.7599 9 14.0399 9 14.6 9H19" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path>
                                            </svg></a>
                                              <a href="<?php echo esc_url( $block['demo']); ?>" target="_blank" class="edit"><svg xmlns="http://www.w3.org/2000/svg" width="20px" height="20px" viewBox="0 0 24 24" fill="none"><path d="M20 4L12 12M20 4V8.5M20 4H15.5M19 12.5V16.8C19 17.9201 19 18.4802 18.782 18.908C18.5903 19.2843 18.2843 19.5903 17.908 19.782C17.4802 20 16.9201 20 15.8 20H7.2C6.0799 20 5.51984 20 5.09202 19.782C4.71569 19.5903 4.40973 19.2843 4.21799 18.908C4 18.4802 4 17.9201 4 16.8V8.2C4 7.0799 4 6.51984 4.21799 6.09202C4.40973 5.71569 4.71569 5.40973 5.09202 5.21799C5.51984 5 6.07989 5 7.2 5H11.5" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path>
                                                </svg></a> 
                                              <div class="form-input">
                                                <input type="checkbox" name="block_states[<?php echo esc_attr($block['block-slug']); ?>]" value="1" <?php echo checked($enabled, true, false); ?> class= "toggleable" />
                                                <span class="slider"></span>
                                              </div>
                                          </div>
                                        </div> <?php 
                                    } else { ?>
                                      <!-- pxtr-admin-widget -->
                                      <div class="pxtr-admin-widget pro d-flex align-center justify-between" data-item="pro">
                                          <div class="pxtr-admin-wid-tittle-area pxtr-admin-f-center d-flex align-center gap-10">
                                              <div class="pxtr-admin-wid-title-icon pxtr-admin-f-center">
                                                <img src=<?php echo esc_url(PXTR_DIR_URL) . esc_url($block['icon']); ?>>
                                              </div>
                                              <h5 class="tittle"><a href="<?php echo esc_url( $block['demo']); ?>" target="_blank"><?php echo esc_html( $block['name']); ?></a></h5>
                                          </div>
                                          <div class="pxtr-admin-wid-btn-area pxtr-admin-f-center d-flex align-center gap-10">
                                              <a href="<?php echo esc_url( $block['doc']); ?>" target="_blank" class="doc"><svg xmlns="http://www.w3.org/2000/svg" width="20px" height="20px" viewBox="0 0 24 24" fill="none" style=""><path d="M9 17H15M9 13H15M9 9H10M13 3H8.2C7.0799 3 6.51984 3 6.09202 3.21799C5.71569 3.40973 5.40973 3.71569 5.21799 4.09202C5 4.51984 5 5.0799 5 6.2V17.8C5 18.9201 5 19.4802 5.21799 19.908C5.40973 20.2843 5.71569 20.5903 6.09202 20.782C6.51984 21 7.0799 21 8.2 21H15.8C16.9201 21 17.4802 21 17.908 20.782C18.2843 20.5903 18.5903 20.2843 18.782 19.908C19 19.4802 19 18.9201 19 17.8V9M13 3L19 9M13 3V7.4C13 7.96005 13 8.24008 13.109 8.45399C13.2049 8.64215 13.3578 8.79513 13.546 8.89101C13.7599 9 14.0399 9 14.6 9H19" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path>
                                            </svg></a>
                                              <a href="<?php echo esc_url( $block['demo']); ?>" target="_blank" class="edit"><svg xmlns="http://www.w3.org/2000/svg" width="20px" height="20px" viewBox="0 0 24 24" fill="none"><path d="M20 4L12 12M20 4V8.5M20 4H15.5M19 12.5V16.8C19 17.9201 19 18.4802 18.782 18.908C18.5903 19.2843 18.2843 19.5903 17.908 19.782C17.4802 20 16.9201 20 15.8 20H7.2C6.0799 20 5.51984 20 5.09202 19.782C4.71569 19.5903 4.40973 19.2843 4.21799 18.908C4 18.4802 4 17.9201 4 16.8V8.2C4 7.0799 4 6.51984 4.21799 6.09202C4.40973 5.71569 4.71569 5.40973 5.09202 5.21799C5.51984 5 6.07989 5 7.2 5H11.5" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path>
                                                </svg></a> 
                                              <div class="form-input">
                                                <input type="checkbox" name="block_states[<?php echo esc_attr($block['block-slug']); ?>]"   />
                                                <a class="overlay" href="https://anantaddons.com/post-extra/" target="_blank"></a>
                                                <span class="slider"></span>
                                              </div>
                                          </div>
                                      </div>
                                      <!-- /pxtr-admin-widget -->
                                    <?php } 
                                  } ?>
                                                            
                                </div>
                              <?php } ?>

                            <?php submit_button(esc_html( 'Save Settings', 'post-extra' ), 'submit pri', 'save-set1', true); ?>
                          </form>
                        </div>

                        <div class="tab-content pxtr-block-builder">
                            <div id="overlay"></div>
                            <div id="popup">
                                <button class="close" id="closePopup">X</button>
                                <h2>Specify where your Template will be applied on your site.</h2>
                                <select id="templateType">
                                    <option value="" disabled selected>Select an option</option>
                                    <option value="all">Entire Site</option>
                                    <option value="home">Front Page</option>
                                    <option value="archive">Post Archive</option>
                                    <option value="single_post">Single post</option>
                                </select>
                                <br><br>
                                <button class="button" id="confirmButton">create template</button>
                            </div>
                            <div class="pxtr-site-builder-container">
                                <div class="pxtr-site-builder-tabs">
                                    <button class="pxtr-builder-tab-button active" temp-type="all">All Templates <span class="dashicons dashicons-admin-home"></span></button>
                                    <button class="pxtr-builder-tab-button" temp-type="frontpage">Frontpage <span class="dashicons dashicons-arrow-right-alt2"></span></button>
                                    <button class="pxtr-builder-tab-button" temp-type="single-post">Single Post <span class="dashicons dashicons-arrow-right-alt2"></span></button>
                                    <button class="pxtr-builder-tab-button" temp-type="post-archive">Post Archive <span class="dashicons dashicons-arrow-right-alt2"></span></button>
                                    <button class="pxtr-builder-tab-button" temp-type="search">Search Page <span class="dashicons dashicons-arrow-right-alt2"></span></button>
                                    <button class="pxtr-builder-tab-button" temp-type="404">404 Page <span class="dashicons dashicons-arrow-right-alt2"></span></button>
                                    <button class="pxtr-builder-tab-button" temp-type="header">Header <span class="dashicons dashicons-arrow-right-alt2"></span></button>
                                    <button class="pxtr-builder-tab-button" temp-type="footer">Footer <span class="dashicons dashicons-arrow-right-alt2"></span></button>
                                </div>
                                <div class="pxtr-site-builder-tabs-content">
                                  <div class="pxtr-site-heading">
                                    <h3 class="pxtr-heading">All Template</h3>
                                    <button class="pxtr-site-builder-create-template hidden">Create Template</button>
                                    <button id="openPopup" class="pxtr-site-builder-create-template-head-foot hidden">Create Template</button>
                                  </div>

                                    <?php // The Loop
                                        if ($query->have_posts()) {
                                            while ($query->have_posts()) {
                                                $query->the_post(); 
                                                $id = get_the_ID(); 
                                                $edit_link = get_edit_post_link($id, 'raw'); 
                                                $template_type    = get_post_meta($id, 'template_type', true);
                                                $display_on = get_post_meta($id, 'pxtr_display_condition', true);
                                              
                                                if($template_type == 'header' || $template_type == 'footer'){
                                                    $temp_type = $template_type;
                                                }else{
                                                    if(in_array("home", $display_on)){
                                                        $temp_type = 'frontpage';
                                                    } else if(in_array("single_post", $display_on)){
                                                        $temp_type = 'single-post';
                                                    } else if(in_array("archive", $display_on)){
                                                        $temp_type = 'post-archive';
                                                    } else if(in_array("search", $display_on)){
                                                        $temp_type = 'search';
                                                    } else if(in_array("not_found", $display_on)){
                                                        $temp_type = '404';
                                                    }
                                                } 
                                                
                                                ?>
                                            
                                                <div class="pxtr-template-type" temp-type="<?php echo esc_attr($temp_type); ?>">
                                                    <div class="pxtr-template-meta">
                                                        <span><?php the_title(); ?></span>
                                                    </div>
                                                    <div class="pxtr-template-control">
                                                        <span class="status-temp <?php echo esc_html(get_post_status($id)); ?>"><?php echo esc_html(get_post_status($id)); ?></span>
                                                        <a class="pxtr-edit-action"  href="<?php echo esc_url($edit_link); ?>"target="_blank"><span class="dashicons dashicons-edit-large"></span></a>
                                                        <!-- <span class="dupe-temp" pid=""><span class="dashicons dashicons-admin-page"></span></span> -->
                                                        <span class="delete-temp" pid="<?php echo esc_attr($id); ?>"><span class="dashicons dashicons-trash"></span></span>
                                                    </div>
                                                    
                                                </div>
                                                
                                            <?php }
                                        } wp_reset_postdata();
                                    ?>
                                </div>
                            </div>
                        </div>
                        <div class="tab-content starter-sites">
                            <?php if(!$this->is_plugin_installed('ananta-sites') || !is_plugin_active($this->retrive_plugin_install_path('ananta-sites'))){ ?>
                                <div class="modal-main">
                                    <div class="modal-image overlay">
                                        <img src="<?php echo esc_url(PXTR_DIR_URL) . 'assets/img/demos.jpg' ?>" alt="">
                                    </div>
                                    <div class="modal-popup">
                                        <div class="modal-popup-content">
                                            <div class="modal-icon">
                                                <img src="<?php echo esc_url(PXTR_DIR_URL) . 'assets/img/anantsite-logo.png' ?>" alt="">
                                            </div>
                                            <div>
                                                <h4>Anant Sites</h4>
                                                <p><?php esc_html_e('Elevate your block-powered blog with 8+ beautiful PostExtra Demos from Anant Sites.','post-extra') ?></p>
                                                <a href="#" class="btn-default ins-ant-site" plug="ananta-sites" status="<?php echo esc_attr($this->plugin_status_check('ananta-sites')); ?>">
                                                    <?php if (!$this->is_plugin_installed('ananta-sites')) {
                                                        esc_html_e('Install Anant Sites', 'post-extra');
                                                    } elseif (!is_plugin_active($this->retrive_plugin_install_path('ananta-sites'))) {
                                                        esc_html_e('Activate Anant Sites', 'post-extra');
                                                    } else {
                                                        esc_html_e( 'Import Demo', 'post-extra' );
                                                    }
                                                    ?>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php } else { 
                                    
                                $theme_data_api = wp_remote_get(esc_url_raw("https://template.anantaddons.com/wp-json/wp/v2/demos?block_categories=31"));

                                $theme_data_api_body = wp_remote_retrieve_body($theme_data_api);
                                $all_demos = json_decode($theme_data_api_body, TRUE);
                                if ($all_demos === null) { ?>
                                    <script type="text/javascript">
                                        window.location.reload();
                                    </script>
                                <?php }
                                foreach($all_demos as $key => $demo){
                                    if( in_array("elementor", $demo['meta']['template_type'])) {
                                        unset($all_demos[$key]);
                                    }
                                }
                                array_values($all_demos);

                                if (count($all_demos) == 0) {
                                    wp_die('There are no demos available for this theme!');
                                } ?>
                                <section class="ali-templates-main">
                                    <!-- Start: Demo Grid -->
                                    <div class="algrid-wrap theme-grid-wrap">
                                        <?php foreach($all_demos as $demo) { ?>
                                            <div class="grid-item" data-theme_type="<?php echo esc_attr(strtolower($demo['meta']['plugin_type'][0])); ?>" data-name="<?php echo esc_attr(strtolower($demo['title']['rendered'])); ?>" >
                                                <?php 
                                                if(strtolower($demo['meta']['plugin_type'][0]) == "pro"){ ?>
                                                    <span class="alribbon <?php echo esc_attr(strtolower($demo['meta']['plugin_type'][0])); ?>">
                                                        <?php echo esc_attr(ucfirst($demo['meta']['plugin_type'][0])); ?>
                                                    </span>
                                                <?php } ?>
                                                <div class="grid-item-images">
                                                    <img src="<?php echo esc_url($demo['meta']['preview_url'][0]); ?>" />
                                                    <div class="grid-item-overlay d-flex align-center justify-center">
                                                        <?php if ($this->is_plugin_installed('post-extra-pro') === false && strtolower($demo['meta']['plugin_type'][0]) == "pro"): ?>
                                                            <a class="demos-link" target="_blank"
                                                                href="<?php echo esc_url($demo['meta']['pro_link'][0]);?>">
                                                                <?php esc_html_e('Buy Now', 'post-extra'); ?>
                                                            </a>
                                                        <?php else: ?>
                                                            <a class="demos-link" href="<?php echo esc_url(admin_url().'admin.php?page=ananta-demo-import&step=2&editor=elementor&theme_id='.$demo['id'].'&preview_url='.esc_url($demo['meta']['preview_link'][0]));?>">
                                                                <?php esc_html_e('Import', 'post-extra'); ?>
                                                            </a>
                                                        <?php endif; ?>
                                                        <a aria-current="page" href="<?php echo !empty($demo['meta']['preview_link'][0]) ? esc_url(admin_url().'admin.php?page=ananta-demo-import&step=preview&editor=elementor&theme_id='.$demo['id'].'&preview_url='.esc_url($demo['meta']['preview_link'][0]).'&pro_link='.esc_url($demo['meta']['pro_link'][0]).'&dtn='.esc_attr($demo['meta']['plugin_name'][0])) : '#'; ?>" class="demos-preview-link">
                                                            <?php esc_html_e('Preview', 'post-extra'); ?>
                                                        </a>
                                                    </div>
                                                </div>
                                                <div class="grid-item-content d-flex justify-between align-center">
                                                <h5><?php echo esc_html($demo['title']['rendered']); ?></h5>
                                                <?php if ($this->is_plugin_installed('post-extra-pro') === false && strtolower($demo['meta']['plugin_type'][0]) == "pro"): ?>
                                                    <a class="pro-demos-link" target="_blank"
                                                        href="<?php echo esc_url($demo['meta']['pro_link'][0]);?>">
                                                        <?php esc_html_e('Buy Now', 'post-extra'); ?>
                                                    </a>
                                                <?php else: ?>
                                                    <a class="import" href="<?php echo esc_url(admin_url().'admin.php?page=ananta-demo-import&&step=2&editor=elementor&theme_id='.$demo['id'].'&preview_url='.esc_url($demo['meta']['preview_link'][0]));?>"><?php esc_html_e('Import', 'post-extra' ); ?></a>
                                                <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php } ?>
                                    </div>
                                    <!-- End: Demo Grid -->
                                </section>
                            <?php } ?>
                        </div>
                        <div class="tab-content table-compare">
                            <div class="pxtr-admin-tb-heading">
                                <h3 class="tittle"><?php esc_html_e('WHY GO WITH PRO?', 'post-extra' ); ?></h3>
                                <span><?php esc_html_e('Just Compare With Post Extra Lite Vs Pro', 'post-extra' ); ?></span>
                            </div>
                            <div class="pxtr-admin-table">
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle pri">
                                    <div class="header">
                                        <h4><?php esc_html_e('Features', 'post-extra' ); ?></h4> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <h5><?php esc_html_e('Free', 'post-extra' ); ?></h5>
                                    </div>
                                    <div class="checkable">
                                        <h5 class="pro"><?php esc_html_e('Pro', 'post-extra' ); ?></h5>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class="pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Basic Features', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class="pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Advanced Features', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-times"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class="pxtr-admin-tb-list">
                                        <span><?php esc_html_e('24+ Blocks', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class="pxtr-admin-tb-list">
                                        <span><?php esc_html_e('38+ Blocks', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-times"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class="pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Basic Blocks', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class="pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Advanced Blocks', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-times"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class="pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Site Builder', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class="pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Header & Footer Builder', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class="pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Premade Sections', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('8+ Page Templates', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('30+ Page Templates', 'post-extra' ); ?></span>
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-times"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Copy & Paste Style Feature', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Reset Style Feature', 'post-extra' ); ?></span>
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Query Builder', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Advanced Query Builder', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-times"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Filter Tab', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-times"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Pagination', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Advanced Pagination', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-times"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Basic Post Layouts', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Advanced Post Layouts', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-times"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('Post Slider', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-times"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('3+ Premade Home page Layouts', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('8+ Premade Home page Layouts', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-times"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('3+ Premade Blog Page Layouts', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('8+ Premade Blog Page Layouts', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-times"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('3+ Premade Archive Pages', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                                <!-- pxtr-admin-feature-table -->
                                <div class="pxtr-admin-tb-tittle">
                                    <div class=" pxtr-admin-tb-list">
                                        <span><?php esc_html_e('8+ Premade Archive Pages', 'post-extra' ); ?></span> 
                                    </div>
                                    <div class="pxtr-admin-tb-offer">
                                    <div class="checkable">
                                        <i class="fas fa-times"></i>
                                    </div>
                                    <div class="checkable">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    </div> 
                                </div>
                                <!-- /pxtr-admin-feature-table -->
                            </div>
                        </div>
                    </div>                    
                </div>
            </div>
        </div>
    <?php }

    public function pxtr_create_temp_type() {
        // // Verify nonce
        if (!isset($_POST['pxtr_admin_nonce']) && !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['pxtr_admin_nonce'])), 'pxtr_admin_nonce_check')) {
            wp_send_json_error('Nonce verification failed');
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions');
        }

        if (isset($_POST['temp_type'])) {
            $temp_type = $_POST['temp_type'];
        }

        if (isset($_POST['show_type'])) {
            $show_type = $_POST['show_type'];
        }

        if($temp_type == 'frontpage'){
            $post_type = 'pxtr_site_builder';
            $post_title = 'Front Page Template';
            $post_meta = array(
                'template_type' => 'body',
                'pxtr_display_condition' => array('home'),
            );
        }else if($temp_type == 'single-post'){
            $post_type = 'pxtr_site_builder';
            $post_title = 'Single Post Page Template';
            $post_meta = array(
                'template_type' => 'body',
                'pxtr_display_condition' => array('single_post'),
            );
            
        }else if($temp_type == 'header'){
            $post_type = 'pxtr_site_builder';
            $post_title = 'Header Template';
            $post_meta = array(
                'template_type' => 'header',
                'pxtr_display_condition' => array($show_type),
            );
            
        }else if($temp_type == 'footer'){
            $post_type = 'pxtr_site_builder';
            $post_title = 'Footer Template';
            $post_meta = array(
                'template_type' => 'footer',
                'pxtr_display_condition' => array($show_type),
            );
            
        }else if($temp_type == 'post-archive'){
            $post_type = 'pxtr_site_builder';
            $post_title = 'Post Archive Page Template';
            $post_meta = array(
                'template_type' => 'body',
                'pxtr_display_condition' => array('archive'),
            );
            
        }else if($temp_type == 'search'){
            $post_type = 'pxtr_site_builder';
            $post_title = 'Search Page Template';
            $post_meta = array(
                'template_type' => 'body',
                'pxtr_display_condition' => array('search'),
            );
            
        }else if($temp_type == '404'){
            $post_type = 'pxtr_site_builder';
            $post_title = '404 Page Template';
            $post_meta = array(
                'template_type' => 'body',
                'pxtr_display_condition' => array('not_found'),
            );
            
        }
        // wp_send_json($temp_type);
        // Insert the custom post
        $post_id = wp_insert_post(array(
            'post_type'    => $post_type,
            'post_title'   => $post_title,
            'post_status'  => 'draft', // Set as 'publish', 'draft', etc.
        ));
        
        if ($post_id && !is_wp_error($post_id)) {
            foreach ($post_meta as $key => $value) {
                update_post_meta($post_id, $key, $value);
            }

            // Get edit link
            $edit_link = get_edit_post_link($post_id, 'raw');
        
            // Send success response with edit link
            wp_send_json_success(array(
                'message' => 'Template created successfully',
                'edit_link' => $edit_link,
            ));
        } else {
            wp_send_json_error('Template Creation Failed');
        }

    }

    public function pxtr_actions() {
        // // Verify nonce
        if (!isset($_POST['pxtr_admin_nonce']) && !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['pxtr_admin_nonce'])), 'pxtr_admin_nonce_check')) {
            wp_send_json_error('Nonce verification failed');
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions');
        }

        if (isset($_POST['post_id'])) {
            $post_id = $_POST['post_id'];

            // Delete the post
            if (wp_delete_post($post_id, true)) {
                wp_send_json_success(array(
                    'message' => "Template with ID $post_id has been deleted.",
                    'edit_link' => $edit_link,
                ));
            } else {
                wp_send_json_error("Failed to delete Template with ID $post_id.");
            }
        }

        if (isset($_POST['demp_post_id']) && isset($_POST['temp_id'])) {
            $demp_post_id = $_POST['demp_post_id'];
            $temp_id = $_POST['temp_id'];
            
            update_post_meta($temp_id, 'pxtr_demo_post_id', $demp_post_id);
            wp_send_json_success('Update Demo Post Meta');
        }
    }

    public function install_plug_ajax() {
        // // Verify nonce
        if (!isset($_POST['pxtr_admin_nonce']) && !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['pxtr_admin_nonce'])), 'pxtr_admin_nonce_check')) {
            wp_send_json_error('Nonce verification failed');
        }

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Insufficient permissions');
        }

        // check plugin name
        if (isset($_POST['plugin_name'])) {
            $plugin = $_POST['plugin_name'];
        }

        /* Get All Plugins Installed In Wordpress */
        $all_wp_plugins = get_plugins();
        $installed_plugins = [];

        $plugin_status = $this->pxtr_get_required_plugin_status($plugin, $all_wp_plugins);
        if ($plugin_status == 'not-installed') {
            $this->install_plugin(['slug' => $plugin]);
            $installed_plugins['installed'][] = $plugin;
            $myplugin = $this->get_plugin_install_path($plugin);
            if ($myplugin) {
                $installed_plugins['activated'][] = !is_null(activate_plugin($myplugin, '', false, false)) ?: $plugin;
            }
            wp_send_json_success('Plugin Installed and activated Successfully');
        } else if ($plugin_status == 'inactive') {
            $myplugin = $this->get_plugin_install_path($plugin);
            if ($myplugin) {
                $installed_plugins['activated'][] = !is_null(activate_plugin($myplugin, '', false, false)) ?: $plugin;
            }
            wp_send_json_success('Plugin Activated Successfully');
        } else if ($plugin_status == 'active') {
            $installed_plugins['activated'][] = $plugin;
            wp_send_json_success('Plugin Installed Successfully');
        }else{
            wp_send_json_error('Something is wrong');
        }
    }

    public function is_plugin_installed($plugin_slug) {
        $all_plugins = get_plugins();
        foreach ($all_plugins as $key => $wp_plugin) {
            $folder_arr = explode("/", $key);
            $folder = $folder_arr[0];
            if ($folder == $plugin_slug) {
                return true;
            }
        }
        return false;
    }

    private function get_plugin_install_path($plugin_slug) {
        $all_plugins = get_plugins();
        foreach ($all_plugins as $key => $wp_plugin) {
            $folder_arr = explode("/", $key);
            $folder = $folder_arr[0];
            if ($folder == $plugin_slug) {
                return (string) $key;
                break;
            }
        }
        return false;
    }

    /**
     * Install Plugin
     *
     * @param array $plugin Required Plugin.
     */
    public function install_plugin($plugin = array()) {

        if (!isset($plugin['slug']) || empty($plugin['slug'])) {
            return esc_html__('Invalid plugin slug', 'post-extra');
        }

        include_once ABSPATH . 'wp-admin/includes/plugin.php';
        include_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        include_once ABSPATH . 'wp-admin/includes/plugin-install.php';

        $api = plugins_api(
            'plugin_information',
            array(
                'slug' => sanitize_key(wp_unslash($plugin['slug'])),
                'fields' => array(
                    'sections' => false,
                ),
            )
        );

        if (is_wp_error($api)) {
            $status['errorMessage'] = $api->get_error_message();
            return $status;
        }

        $skin = new WP_Ajax_Upgrader_Skin();
        $upgrader = new Plugin_Upgrader($skin);
        $result = $upgrader->install($api->download_link);

        if (is_wp_error($result)) {
            return $result->get_error_message();
        } elseif (is_wp_error($skin->result)) {
            return $skin->result->get_error_message();
        } elseif ($skin->get_errors()->has_errors()) {
            return $skin->get_error_messages();
        } elseif (is_null($result)) {
            global $wp_filesystem;

            // Pass through the error from WP_Filesystem if one was raised.
            if ($wp_filesystem instanceof WP_Filesystem_Base && is_wp_error($wp_filesystem->errors) && $wp_filesystem->errors->has_errors()) {
                return esc_html($wp_filesystem->errors->get_error_message());
            }

            return esc_html__('Unable to connect to the filesystem. Please confirm your credentials.', 'post-extra');
        }

        /* translators: %s plugin name. */
        return sprintf(esc_html__('Successfully installed "%s" plugin!', 'post-extra'), $api->name);
    }

    public function retrive_plugin_install_path($plugin_slug) {
        include_once ABSPATH . 'wp-admin/includes/plugin.php';
        $all_plugins = get_plugins();
        foreach ($all_plugins as $key => $wp_plugin) {
            $folder_arr = explode("/", $key);
            $folder = $folder_arr[0];
            if ($folder == $plugin_slug) {
                return (string) $key;
                break;
            }
        }
        return false;
    }

    private function pxtr_get_required_plugin_status($plugin, $all_plugins) {
        $response = 'not-installed';
        foreach ($all_plugins as $key => $wp_plugin) {
            $folder_arr = explode("/", $key);
            $folder = $folder_arr[0];
            if ($folder == $plugin) {
                if (is_plugin_inactive($key)) {
                    $response = 'inactive';
                } else {
                    $response = 'active';
                }
                return $response;
            }
        }
        return $response;

    }
    private function plugin_status_check($plug_slug){
        $status = '';
        if (!$this->is_plugin_installed($plug_slug)) {
            $status = 'not-installed';
        } elseif (!is_plugin_active($this->retrive_plugin_install_path($plug_slug))) {
            $status = 'not-active';
        } else {
            $status = 'active';
        }
        return $status;
    }
}

$admin_page = new PXTR_ADMIN();
