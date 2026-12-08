<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class MultisiteGlobalContent {
    private $main_site_url;

    public function __construct() {
        if (!is_multisite() || is_main_site()) {
            return; // Only run on subsites in a multisite network
        }

        $this->main_site_url = get_site_url(get_network()->site_id); // Get main site URL

        add_action('admin_menu', [$this, 'add_admin_page']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        //add_action('init', [$this, 'register_page_routes']);
        //add_filter('template_include', [$this, 'render_dynamic_page_template']);
        add_filter('wp_nav_menu_items', [$this, 'add_main_site_pages_to_menu'], 10, 2);

        //add_action('the_post', [$this, 'the_post'], 10, 2);
        //add_action('the_content', [$this, 'the_content'], 10, 2);

        add_action('wp', [$this, 'wp'], 10, 2);
    }

    public function wp($wp) {
        if (is_main_site()) {
            return;
        }

        if( is_404() ){
            global $wp_query;
            global $post;

            switch_to_blog(get_main_site_id());
            $main_page = get_page_by_path(get_query_var('pagename'));

            // Elementor Hooks
            if ($main_page && class_exists("\\Elementor\\Plugin")) {
                $pluginElementor = \Elementor\Plugin::instance();
                $contentElementor = $pluginElementor->frontend->get_builder_content_for_display($main_page->ID, true);
                $main_page->post_content = $contentElementor;
            }

            restore_current_blog();

            if ($main_page) {
                // reset 404
                status_header( 200 );
                $wp_query->is_page = true;
                $wp_query->is_404=false;

                // set the page
                $post = $main_page;
                setup_postdata($post);
            }
        }
    }

    public function the_post($post) {
        if (is_main_site()) {
            return;
        }
    }

    public function the_content($content) {
        if (is_main_site()) {
            return $content;
        }
    }

    // Add admin page to display main site pages
    public function add_admin_page() {
        add_menu_page(
            'Main Site Pages',
            'Main Site Pages',
            'manage_options',
            'main-site-pages',
            [$this, 'render_admin_page'],
            'dashicons-networking',
            20
        );
    }

    // Enqueue styles and scripts
    public function enqueue_scripts($hook) {
        if ($hook !== 'toplevel_page_main-site-pages') {
            return;
        }

        wp_enqueue_style('main-site-page-viewer', plugins_url('style.css', __FILE__));
    }

    // Render the admin page with a table layout
    public function render_admin_page() {
        $pages = $this->fetch_main_site_pages();

        if (is_wp_error($pages)) {
            echo '<div class="error"><p>Error fetching main site pages: ' . $pages->get_error_message() . '</p></div>';
            return;
        }

        echo '<div class="wrap">';
        echo '<h1>Main Site Pages</h1>';

        if (empty($pages)) {
            echo '<p>No pages found on the main site.</p>';
            echo '</div>';
            return;
        }

        echo '<table class="widefat fixed striped">';
        echo '<thead>';
        echo '<tr>';
        echo '<th scope="col" class="manage-column column-title">Title</th>';
        echo '<th scope="col" class="manage-column column-author">Author</th>';
        echo '<th scope="col" class="manage-column column-date">Date</th>';
        echo '</tr>';
        echo '</thead>';
        echo '<tbody>';

        foreach ($pages as $page) {
            // Generate the local URL for the dynamically rendered page
            $local_url = home_url('/main-page/' . $page['slug']);
    
            echo '<tr>';
            echo '<td class="column-title"><strong><a href="' . esc_url($local_url) . '" target="_blank">' . esc_html($page['title']['rendered']) . '</a></strong></td>';
            echo '<td class="column-author">' . esc_html($page['author']) . '</td>';
            echo '<td class="column-date">' . date_i18n(get_option('date_format'), strtotime($page['date'])) . '</td>';
            echo '</tr>';
        }

        echo '</tbody>';
        echo '</table>';
        echo '</div>';
    }


    // Fetch main site pages using the REST API
    private function fetch_main_site_pages() {
        $response = wp_remote_get($this->main_site_url . '/wp-json/wp/v2/pages', ['timeout' => 15]);

        if (is_wp_error($response)) {
            return $response;
        }

        $body = wp_remote_retrieve_body($response);
        return json_decode($body, true);
    }

    //Fetch a single page by slug from the main site
    private function fetch_main_site_page_by_slug($slug) {
        $response = wp_remote_get($this->main_site_url . '/wp-json/wp/v2/pages?slug=' . $slug, ['timeout' => 15]);

        if (is_wp_error($response)) {
            return null;
        }

        $body = wp_remote_retrieve_body($response);
        $pages = json_decode($body, true);

        return !empty($pages) ? $pages[0] : null;
    }

    // Directly output the virtual page
    private function output_virtual_page($page) {
        ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?php echo esc_html($page['title']['rendered']); ?></title>
            <?php wp_head(); ?>
            
        </head>
        <body <?php body_class(); ?>>
            <div id="content" class="site-content">
                <article>
                    <header>
                        <h1><?php echo esc_html($page['title']['rendered']); ?></h1>
                    </header>
                    <div class="entry-content">
                        <?php echo wp_kses_post($page['content']['rendered']); ?>
                    </div>
                </article>
            </div>
            <?php wp_footer(); ?>
        </body>
        </html>
        <?php
    }



    // Add main site pages to the menu editor
    public function add_main_site_pages_to_menu($items, $args) {
        if (!is_admin()) {
            return $items;
        }

        $pages = $this->fetch_main_site_pages();
        if (is_wp_error($pages)) {
            return $items;
        }

        foreach ($pages as $page) {
            $items .= '<li class="menu-item">
                <input type="hidden" class="menu-item-data" value="' . esc_url(home_url('/main-page/' . $page['slug'])) . '" />
                <span class="menu-item-title">' . esc_html($page['title']['rendered']) . '</span>
            </li>';
        }

        return $items;
    }
}

new MultisiteGlobalContent();
