<?php
/**
 * Plugin Name:       PostExtra
 * Description:       A powerful and intuitive post display plugin for WordPress Gutenberg, offering dynamic grids, lists, and sliders for creating stunning blogs and news sites.
 * Plugin URL:        https://anantaddons.com/post-extra/
 * Version:           1.3.3
 * Author:            Anantsites, Anantaddons
 * Author URI:        https://anantaddons.com/
 * License:           GPLv3
 * License URI:       https://opensource.org/licenses/GPL-3.0
 * Text Domain:       post-extra
 **/

 if (!defined('ABSPATH') ) : exit(); endif; // no direct access allowed

// Prevent activation if Pro version is active
if ( ! function_exists( 'pxtr_is_pro_active' ) ) {
    function pxtr_is_pro_active() {
        return defined( 'PXTR_VERSION' );
    }
}

if ( pxtr_is_pro_active() ) {
    add_action( 'admin_init', 'pxtr_deactivate_free' );
    function pxtr_deactivate_free() {
        deactivate_plugins( plugin_basename( __FILE__ ) );
    }

    add_action( 'admin_notices', 'pxtr_pro_active_notice' );
    function pxtr_pro_active_notice() {
        ?>
        <div class="notice notice-error">
            <p><?php esc_html_e( 'The free version of Post Extra cannot be activated while the Pro version is active.', 'post-extra' ); ?></p>
        </div>
        <?php
    }

    return;
}

if ( ! function_exists( 'pe_fs' ) ) {
    // Create a helper function for easy SDK access.
    function pe_fs() {
        global $pe_fs;

        if ( ! isset( $pe_fs ) ) {
            // Include Freemius SDK.
            require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
            $pe_fs = fs_dynamic_init( array(
                'id'                  => '18191',
                'slug'                => 'post-extra',
                'premium_slug'        => 'post-extra-pro',
                'type'                => 'plugin',
                'public_key'          => 'pk_4890dd1c480e0421212cc33311233',
                'is_premium'          => false,
                // If your plugin is a serviceware, set this option to false.
                'has_premium_version' => true,
                'has_addons'          => false,
                'has_paid_plans'      => true,
                'menu'                => array(
                    'slug'           => 'pxtr-admin',
                ),
            ) );
        }

        return $pe_fs;
    }

    // Init Freemius.
    pe_fs();
    // Signal that SDK was initiated.
    do_action( 'pe_fs_loaded' );
}

if(!defined('PXTR_VERSION')){
	define('PXTR_VERSION', '1.3.3');
	define('PXTR_FILE', __FILE__);
	define('PXTR_DIR_PATH', plugin_dir_path(PXTR_FILE));
	define('PXTR_DIR_URL', plugin_dir_url(PXTR_FILE));
	define('PXTR_MIN_PHP_VERSION', '7.4');

	require_once PXTR_DIR_PATH . "post-meta.php";

	/**
	 * Add custom block category
	 */
	function pxtr_blocks_categories($categories)
	{
		$custom_categories = array(
			array(
				'slug'  => 'post-extra',
				'title' => __('Post Extra Blocks', 'post-extra'),
			),
			array(
				'slug'  => 'post-extra-single-post',
				'title' => __('Sinlge Post Blocks ( Post Extra )', 'post-extra'),
			),
			array(
				'slug'  => 'post-extra-archive-post',
				'title' => __('Archive Post Blocks ( Post Extra )', 'post-extra'),
			),
		);
	
		$categories = array_filter(
			$categories,
			function ($category) use ($custom_categories) {
				return !in_array($category['slug'], array_column($custom_categories, 'slug'));
			}
		);
	
		$screen = get_current_screen();
		if ($screen && $screen->post_type === 'pxtr_site_builder') {
			$post_id = get_the_ID();
			if ($post_id) {
				$selected_template = get_post_meta($post_id, 'pxtr_display_condition', true);
				if (in_array( 'single_post', $selected_template , true )) {
					$custom_categories = array(
						array(
							'slug'  => 'post-extra-single-post',
							'title' => __('Single Post Blocks ( Post Extra )', 'post-extra'),
						),
						array(
							'slug'  => 'post-extra',
							'title' => __('Post Extra Blocks', 'post-extra'),
						),
						array(
							'slug'  => 'post-extra-archive-post',
							'title' => __('Archive Post Blocks ( Post Extra )', 'post-extra'),
						),
					);
				} else if (in_array( 'archive', $selected_template , true ) || in_array( 'search', $selected_template , true )) {
					$custom_categories = array(
						array(
							'slug'  => 'post-extra-archive-post',
							'title' => __('Archive Post Blocks ( Post Extra )', 'post-extra'),
						),
						array(
							'slug'  => 'post-extra',
							'title' => __('Post Extra Blocks', 'post-extra'),
						),
						array(
							'slug'  => 'post-extra-single-post',
							'title' => __('Single Post Blocks ( Post Extra )', 'post-extra'),
						),
					);
				}
			}
		}
	
		$categories = array_merge($custom_categories, $categories);
	
		return $categories;
	}
	require PXTR_DIR_PATH . 'blocks/compileStyle.php';
	// Block Categories
	if (version_compare(get_bloginfo('version'), '5.8', '>=')) {
		add_filter('block_categories_all', 'pxtr_blocks_categories', PHP_INT_MAX );
	} else {
		add_filter('block_categories', 'pxtr_blocks_categories', PHP_INT_MAX );
	}

	/**regidter block scripts*/
	add_action( 'enqueue_block_editor_assets', function(){
		wp_enqueue_script(
			'post-extra-editor-script',
			PXTR_DIR_URL .('build/index.js'),
			[
				'wp-i18n', 
				'wp-element', 
				'wp-blocks', 
				'wp-components', 
				'wp-editor', 
				'wp-data', 
				'wp-plugins',
			],
			PXTR_VERSION,
			true 
		);
		wp_localize_script(
			'post-extra-editor-script',
			'js_data',
			array(
				'placeholder_url' => PXTR_DIR_URL . 'assets/img/placeholder.png',
				'demo_author' => PXTR_DIR_URL . 'assets/img/demo-author.png',
			)
		);
	} );

	add_action( 'init', function(){
		wp_enqueue_style(
			'post-extra-style',
			PXTR_DIR_URL .('assets/css/style.css'),
			array(), 
			PXTR_VERSION
		); 
	} );

	add_action( 'init', function () {
		require PXTR_DIR_PATH . 'blocks/defaults.php';

		register_block_type(
			'post-extra/post-blog-2',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/post-blog-2']['attributes'],
				'render_callback' => 'pxtr_post_blog_2_render_callback',
				'category'    => 'post-extra',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		register_block_type(
			'post-extra/post-blog-1',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/post-blog-1']['attributes'],
				'render_callback' => 'pxtr_post_blog_1_render_callback',
				'category'    => 'post-extra',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		register_block_type(
			'post-extra/post-list-1',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/post-list-1']['attributes'],
				'render_callback' => 'pxtr_post_list_1_render_callback',
				'category'    => 'post-extra',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		register_block_type(
			'post-extra/post-list-2',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/post-list-2']['attributes'],
				'render_callback' => 'pxtr_post_list_2_render_callback',
				'category'    => 'post-extra',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		register_block_type(
			'post-extra/news-ticker',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/news-ticker']['attributes'],
				'render_callback' => 'pxtr_news_ticker_render_callback',
				'category'    => 'post-extra',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		register_block_type(
			'post-extra/section',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'category'    => 'post-extra',
				'supports' => array(
					'align' => array( 'center', 'wide', 'full' )
				),
			]
		);
		register_block_type(
			'post-extra/heading',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'category'    => 'post-extra',
			]
		);
		register_block_type(
			'post-extra/post-grid-1',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/post-grid-1']['attributes'],
				'render_callback' => 'pxtr_post_grid_render_callback',
				'category'    => 'post-extra',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		register_block_type(
			'post-extra/post-grid-2',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/post-grid-2']['attributes'],
				'render_callback' => 'pxtr_post_grid_2_render_callback',
				'category'    => 'post-extra',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		register_block_type(
			'post-extra/advanced-image',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'category'    => 'post-extra',
			]
		);
		register_block_type(
			'post-extra/paragraph',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'category'    => 'post-extra',
			]
		);
		register_block_type(
			'post-extra/creative-button',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'category'    => 'post-extra',
			]
		);
		register_block_type(
			'post-extra/social-icons',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'category'    => 'post-extra',
			]
		);
		register_block_type(
			'post-extra/taxonomy',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/taxonomy']['attributes'],
				'render_callback' => 'pxtr_taxonomy_render_callback',
				'category'    => 'post-extra',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
	
		// Single Post builder Blocks 
		register_block_type(
			'post-extra/post-title',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/post-title']['attributes'],
				'render_callback' => 'pxtr_single_post_title_render_callback',
				'category'    => 'post-extra-single-post',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		register_block_type(
			'post-extra/post-content',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/post-content']['attributes'],
				'render_callback' => 'pxtr_single_post_content_render_callback',
				'category'    => 'post-extra-single-post',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		register_block_type(
			'post-extra/post-img',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/post-img']['attributes'],
				'render_callback' => 'pxtr_single_post_img_render_callback',
				'category'    => 'post-extra-single-post',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		register_block_type(
			'post-extra/post-categories',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/post-categories']['attributes'],
				'render_callback' => 'pxtr_single_post_categories_render_callback',
				'category'    => 'post-extra-single-post',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		register_block_type(
			'post-extra/post-meta',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/post-meta']['attributes'],
				'render_callback' => 'pxtr_single_post_meta_render_callback',
				'category'    => 'post-extra-single-post',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		register_block_type(
			'post-extra/post-social-share',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/post-social-share']['attributes'],
				'render_callback' => 'pxtr_single_post_social_share_render_callback',
				'category'    => 'post-extra-single-post',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		register_block_type(
			'post-extra/post-navigation',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/post-navigation']['attributes'],
				'render_callback' => 'pxtr_single_post_navigation_render_callback',
				'category'    => 'post-extra-single-post',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		register_block_type(
			'post-extra/post-author',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/post-author']['attributes'],
				'render_callback' => 'pxtr_single_post_author_render_callback',
				'category'    => 'post-extra-single-post',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		register_block_type(
			'post-extra/post-comment',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/post-comment']['attributes'],
				'render_callback' => 'pxtr_single_post_comment_render_callback',
				'category'    => 'post-extra-single-post',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
		
		// Single Post builder Blocks 
		register_block_type(
			'post-extra/archive-title',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/archive-title']['attributes'],
				'render_callback' => 'pxtr_post_archive_title_render_callback',
				'category'    => 'post-extra-archive-post',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		); 
		register_block_type(
			'post-extra/archive-post-grid-1',
			[
				'style' => 'post-extra-editor-style',
				'editor-script' => 'post-extra-editor-script',
				'attributes' => $defaultValues['post-extra/archive-post-grid-1']['attributes'],
				'render_callback' => 'pxtr_archive_post_grid_one_render_callback',
				'category'    => 'post-extra-archive-post',
				'supports' => array(
					'align' => array( 'wide', 'full', 'center' )
				),
			]
		);
	} );
	require_once PXTR_DIR_PATH."includes/post-extra-utils.php";
	require_once PXTR_DIR_PATH."blocks/post-blog-2/block.php";
	require_once PXTR_DIR_PATH."blocks/post-blog-1/block.php";
	require_once PXTR_DIR_PATH."blocks/post-list-1/block.php";
	require_once PXTR_DIR_PATH."blocks/post-list-2/block.php";
	require_once PXTR_DIR_PATH."blocks/news-ticker/block.php";
	require_once PXTR_DIR_PATH."blocks/post-grid-1/block.php";
	require_once PXTR_DIR_PATH."blocks/post-grid-2/block.php";
	require_once PXTR_DIR_PATH."blocks/taxonomy/block.php";
	
	// Single Post builder Blocks 
	require_once PXTR_DIR_PATH."blocks/single-post/post-title/block.php";
	require_once PXTR_DIR_PATH."blocks/single-post/post-content/block.php";
	require_once PXTR_DIR_PATH."blocks/single-post/post-img/block.php";
	require_once PXTR_DIR_PATH."blocks/single-post/post-categories/block.php";
	require_once PXTR_DIR_PATH."blocks/single-post/post-meta/block.php";
	require_once PXTR_DIR_PATH."blocks/single-post/post-social-share/block.php";
	require_once PXTR_DIR_PATH."blocks/single-post/post-navigation/block.php";
	require_once PXTR_DIR_PATH."blocks/single-post/post-author-box/block.php";
	require_once PXTR_DIR_PATH."blocks/single-post/post-comment/block.php";
	
	// Archive Post builder Blocks 
	require_once PXTR_DIR_PATH."blocks/archive-post/archive-title/block.php";
	require_once PXTR_DIR_PATH."blocks/archive-post/archive-post-grid-1/block.php";

	function pxtr_block_assets(){
		// Styles.
		wp_enqueue_style(
			'post-extra-blocks-font-awesome-6',
			PXTR_DIR_URL .('assets/css/all.min.css'), 
			array(), 
			PXTR_VERSION
		);
		wp_enqueue_style(
			'post-extra-fonticonpicker-base',
			PXTR_DIR_URL .('assets/css/fonticonpicker.base-theme.react.css'),
			array(), 
			PXTR_VERSION
		); 
		wp_enqueue_style(
			'post-extra-fonticonpicker-material',
			PXTR_DIR_URL .('assets/css/fonticonpicker.material-theme.react.css'),
			array(), 
			PXTR_VERSION
		); 
		// Scripts.
		wp_enqueue_script('post-extra-ticker', PXTR_DIR_URL .('assets/js/acmeticker.min.js'), array('jquery'), PXTR_VERSION, true );
		$pxtrGlobalV = array(
			'pxtrSliderUrl' => PXTR_DIR_URL . 'assets/js/custom.js',
		);
		wp_enqueue_script('post-extra-cust', PXTR_DIR_URL .('assets/js/custom.js'), array(), PXTR_VERSION, true );
		wp_localize_script('post-extra-ticker-global', 'pxtrGlobalV', $pxtrGlobalV);
	}

	// Hook: Frontend assets.
	add_action('enqueue_block_assets', 'pxtr_block_assets');

	add_action('plugins_loaded', 'pxtr_initialize');

	function pxtr_initialize() {
		require_once PXTR_DIR_PATH . 'includes/post-extra-site-builder.php';
		PXTR_SITE_BUILDER::instance();

		require_once PXTR_DIR_PATH . 'includes/admin/admin.php';
		if (!current_theme_supports('menus')) {
			add_theme_support('menus');
		}
	}
	function pxtr_activation() {
		global $wp_rewrite;
		$wp_rewrite->set_permalink_structure('/%postname%/');
		$wp_rewrite->flush_rules();
	}
	register_activation_hook(__FILE__, 'pxtr_activation');
}