<?php

class DPC_Module_Professional_Author implements DPC_Module_Interface {

    public $dpc                     = null;
    public $isSubmodule             = true;
    public $moduleDirectory         = 'professional/';
    public $moduleTitle             = '';
    public $optionsHook             = 'dpc-professional-author';
    public $settingsFile            = false;
    public $settings                = array();
    public $items                   = array();


    function __construct(&$dpc){
        $this->settingsFile         = dirname(__FILE__) . '/settings.xml';
        $this->dpc                  = $dpc;
        $this->moduleTitle          = esc_html__('Author settings', 'delucks-seo');
        $this->settings             = $this->dpc->getModuleSettings('professional_author');
        // Early exit if module is disabled
        if ( ! $this->dpc->moduleIsActive( 'professional_author' ) ) {
            return;
        }

        add_shortcode('dpc_author', array($this, 'author_social_shortcode'));
        add_shortcode('author_social', array($this, 'author_social_shortcode'));
        add_shortcode('dpc_author_social', array($this, 'author_social_shortcode'));
        
        // Register taxonomy for multiple authors
        add_action('init', array($this, 'register_authors_taxonomy'));
        
        // Hook to save multiple authors when post is saved
        add_action('save_post', array($this, 'save_multiple_authors'), 10, 3);
        
        // Create taxonomy terms when user is created or updated
        add_action('user_register', array($this, 'create_author_term'));
        add_action('profile_update', array($this, 'create_author_term'));

        // Register gutenberg block
        if ( did_action( 'init' ) ) {
            $this->register_author_block();
        } else {
            add_action( 'init', array( $this, 'register_author_block' ) );
        }

        // Enqueue frontend styles for shortcode and block
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'));
        
        // Add block category
        add_filter( 'block_categories_all', array( $this, 'add_block_category' ), 10, 2 );
    }

    public function adminSettingsHead(){ }
    public function registerWidgets(){ }
    public function adminHead(){ }
    public function adminSettings()                                                 { $this->dpc->parseSettingsByXml($this->settingsFile, 'general'); }
    public function executeFrontendActions()                                        {
        add_action('wp_head', array($this, 'printAuthorSchema'), 10); 
		add_action('wp_enqueue_scripts', array($this, 'enqueueFrontendStyles'));
		
		// For webseide theme: Display co-authors in header and footer
		$current_theme = get_template();
		if (in_array($current_theme, array('webseide'))) {
			// Hook into theme's author display to show co-authors
			// The theme displays author in entry-footer, so we'll add co-authors after that
			add_action('wp_footer', array($this, 'display_webseide_coauthors_script'), 5);
			add_filter('the_content', array($this, 'display_webseide_coauthors_content'), 99);
		}
	}
	
	/**
	 * Display co-authors for webseide theme using JavaScript injection
	 * This ensures co-authors appear after the theme's author box
	 */
	public function display_webseide_coauthors_script() {
		if (!is_singular('post')) {
			return;
		}
		
		$post_id = get_the_ID();
		$authors = $this->get_post_authors($post_id);
		
		// If only one author, theme already displays it, so skip
		if (count($authors) <= 1) {
			return;
		}
		
		// Get co-authors HTML (skip primary as theme shows it)
		$coauthors_html = $this->get_webseide_coauthors_html($authors, $post_id, true);
		
		if (empty($coauthors_html)) {
			return;
		}
		
		// Output JavaScript to inject co-authors after theme's author box
		$coauthors_html_json = wp_json_encode($coauthors_html, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
		echo '<script type="text/javascript">
		(function() {
			var authorBox = document.querySelector(".webseide-author-info");
			if (authorBox && authorBox.parentElement) {
				var coauthorsHTML = ' . $coauthors_html_json . ';
				var tempDiv = document.createElement("div");
				tempDiv.innerHTML = coauthorsHTML;
				while (tempDiv.firstChild) {
					authorBox.parentElement.insertBefore(tempDiv.firstChild, authorBox.nextSibling);
				}
			}
		})();
		</script>';
	}
	
	/**
	 * Display co-authors for webseide theme in content area (after author box)
	 */
	public function display_webseide_coauthors_content($content) {
		if (!is_singular('post') || !in_the_loop()) {
			return $content;
		}
		
		$post_id = get_the_ID();
		$authors = $this->get_post_authors($post_id);
		
		// If only one author, theme already displays it, so skip
		if (count($authors) <= 1) {
			return $content;
		}
		
		// Check if theme's author box is in the content (footer area)
		// We'll add co-authors after the entry-footer
		if (strpos($content, 'webseide-author-info') !== false) {
			$coauthors_html = $this->get_webseide_coauthors_html($authors, $post_id, true);
			// Insert co-authors after the theme's author box (after entry-footer)
			$content = preg_replace(
				'/(<footer class="entry-footer">.*?<\/footer>)/s',
				'$1' . $coauthors_html,
				$content,
				1
			);
		}
		
		return $content;
	}
	
	/**
	 * Get HTML for co-authors in webseide theme style
	 */
	private function get_webseide_coauthors_html($authors, $post_id, $skip_primary = false) {
		if (empty($authors) || count($authors) <= 1) {
			return '';
		}
		
		// Sort authors: primary first, then co-authors in chronological order
		$post = get_post($post_id);
		$primary_author_id = $post ? $post->post_author : 0;
		
		// Separate primary and co-authors
		$primary_author = null;
		$co_authors = array();
		
		foreach ($authors as $author) {
			if ($author->ID == $primary_author_id) {
				$primary_author = $author;
			} else {
				$co_authors[] = $author;
			}
		}
		
		// If skipping primary (theme already shows it), only show co-authors
		if ($skip_primary) {
			$authors_to_display = $co_authors;
		} else {
			// Primary first, then co-authors
			$authors_to_display = array();
			if ($primary_author) {
				$authors_to_display[] = $primary_author;
			}
			$authors_to_display = array_merge($authors_to_display, $co_authors);
		}
		
		if (empty($authors_to_display)) {
			return '';
		}
		
		$output = '';
		foreach ($authors_to_display as $author) {
			$output .= $this->get_webseide_single_author_html($author);
		}
		
		return $output;
	}
	
	/**
	 * Get HTML for a single author in webseide theme style
	 */
	private function get_webseide_single_author_html($author) {
		$profilePage = get_the_author_meta('profile_page', $author->ID);
		if (empty($profilePage)) {
			$profilePage = esc_url(get_author_posts_url($author->ID, $author->user_nicename));
		}
		$profilePageExternal = (strpos($profilePage, home_url()) === false);
		
		// Get author image (profile_image first, then Gravatar)
		$img = get_the_author_meta('profile_image', $author->ID);
		if (empty($img)) {
			$user_email = get_the_author_meta('user_email', $author->ID);
			$img = !empty($user_email) ? get_avatar_url($user_email) : false;
		}
		
		$output = '<div class="webseide-author-info ' . ($img ? 'author-has-image' : '') . '">';
		
		if ($img) {
			$output .= '<div class="author-left-content">';
			$output .= '<a href="' . esc_url($profilePage) . '"' . ($profilePageExternal ? ' target="_blank"' : '') . '><img src="' . esc_url($img) . '" /></a>';
			$output .= '</div>';
		}
		
		$output .= '<div class="author-right-content">';
		$output .= '<h2 class="author-name"><span><a href="' . esc_url($profilePage) . '"' . ($profilePageExternal ? ' target="_blank"' : '') . '>' . esc_html($author->display_name) . '</a></span></h2>';
		
		$bio = get_the_author_meta('description', $author->ID);
		if (!empty($bio)) {
			$output .= '<div class="author-bio">' . wp_kses_post($bio) . '</div>';
		}
		
		// Get social links
		$social = $this->getAuthorAdditionalProfileFields($author->ID);
		if (!empty($social)) {
			$output .= '<div class="author-social">' . $social . '</div>';
		}
		
		$output .= '</div>';
		$output .= '</div>';
		
		return $output;
	}

    /**
     * Register the author box Gutenberg block
     */
    public function register_author_block() {
        if (!function_exists('register_block_type')) {
            return;
        }

        // Path to the block.json file
        $block_json = dirname(__FILE__) . '/blocks/block.json';
        
        // Check if block.json exists
        if (!file_exists($block_json)) {
            return;
        }

        // Register the block type
        register_block_type($block_json, array(
            'render_callback' => array($this, 'render_author_box_block'),
        ));
    }

    /**
     * Add custom block category
     */
    public function add_block_category($categories, $post) {
        return array_merge(
            $categories,
            array(
                array(
                    'slug' => 'dpc-blocks',
                    'title' => __('Delucks SEO', 'delucks-seo'),
                    'icon' => null,
                ),
            )
        );
    }
	
	public function enqueueFrontendStyles() {
        wp_enqueue_style('frontend', plugins_url('assets/css/frontend.css', __FILE__), array(), DPC_VERSION);
	}

    public function executeBackendActions(){
        add_filter('user_contactmethods', array($this, 'addUserProfileFields'), 10, 1);
        add_action('dpc-social-shortcode', array($this, 'getAuthorAdditionalProfileFields'));
        add_filter('get_the_author_description', 'wptexturize');    /* Add content filters to the output of the description */
        add_filter('get_the_author_description', 'convert_chars');  /* Add content filters to the output of the description */
        add_filter('get_the_author_description', 'wpautop');        /* Add content filters to the output of the description */
        
        // Add meta box for multiple authors
        add_action('add_meta_boxes', array($this, 'add_multiple_authors_meta_box'));
        
        // Create terms for existing users on plugin activation
        add_action('admin_init', array($this, 'create_terms_for_existing_users'));
    }
  
    /**
     * Register custom taxonomy for multiple authors
     */
    public function register_authors_taxonomy() {
        $labels = array(
            'name' => _x('Co-Authors', 'Taxonomy General Name', 'delucks-seo'),
            'singular_name' => _x('Co-Author', 'Taxonomy Singular Name', 'delucks-seo'),
            'menu_name' => __('Co-Authors', 'delucks-seo'),
            'all_items' => __('All Co-Authors', 'delucks-seo'),
            'edit_item' => __('Edit Co-Author', 'delucks-seo'),
            'view_item' => __('View Co-Author', 'delucks-seo'),
            'update_item' => __('Update Co-Author', 'delucks-seo'),
            'add_new_item' => __('Add New Co-Author', 'delucks-seo'),
            'new_item_name' => __('New Co-Author Name', 'delucks-seo'),
            'search_items' => __('Search Co-Authors', 'delucks-seo'),
            'not_found' => __('No co-authors found', 'delucks-seo'),
        );
        
        $args = array(
            'labels' => $labels,
            'hierarchical' => false,
            'public' => true,
            'show_ui' => true,
            'show_admin_column' => false,
            'show_in_nav_menus' => false,
            'show_tagcloud' => false,
            'show_in_rest' => true,
            'meta_box_cb' => false, // We'll use our own meta box
        );
        
        register_taxonomy('dpc_coauthors', array('post'), $args);
    }
    
    /**
     * Create taxonomy term for a user
     */
    public function create_author_term($user_id) {
        $user = get_user_by('id', $user_id);
        if (!$user) {
            return;
        }
        
        // Only create terms for users with author capabilities
        if (!in_array('author', $user->roles) && 
            !in_array('editor', $user->roles) && 
            !in_array('administrator', $user->roles)) {
            return;
        }
        
        $term_slug = $user->user_login;
        $term_name = $user->display_name;
        
        // Check if term already exists
        $existing_term = term_exists($term_slug, 'dpc_coauthors');
        
        if (!$existing_term) {
            // Create new term
            wp_insert_term(
                $term_name,
                'dpc_coauthors',
                array(
                    'slug' => $term_slug,
                    'description' => $user_id
                )
            );
        } else {
            // Update existing term
            wp_update_term($existing_term['term_id'], 'dpc_coauthors', array(
                'name' => $term_name,
                'description' => $user_id
            ));
        }
    }
    
    /**
     * Create terms for existing users
     */
    public function create_terms_for_existing_users() {
        // Only run once
        if (get_option('dpc_coauthors_terms_created')) {
            return;
        }
        
        $users = get_users(array(
            'role__in' => array('author', 'editor', 'administrator')
        ));
        
        foreach ($users as $user) {
            $this->create_author_term($user->ID);
        }
        
        update_option('dpc_coauthors_terms_created', true);
    }
    
    /**
     * Add meta box for multiple authors selection
     */
    public function add_multiple_authors_meta_box() {
        $post_types = get_post_types(array('public' => true));
        
        foreach ($post_types as $post_type) {
            add_meta_box(
                'dpc_multiple_authors',
                __('Co-Authors', 'delucks-seo'),
                array($this, 'render_multiple_authors_meta_box'),
                $post_type,
                'side',
                'default'
            );
        }
    }
    
    /**
     * Render multiple authors meta box
     */
    public function render_multiple_authors_meta_box($post) {
        wp_nonce_field('dpc_save_multiple_authors', 'dpc_multiple_authors_nonce');
        
        // Get all users with author capabilities
        $users = get_users(array(
            'role__in' => array('author', 'editor', 'administrator'),
            'orderby' => 'display_name'
        ));
        
        // Get currently selected authors from taxonomy
        $selected_authors = wp_get_post_terms($post->ID, 'dpc_coauthors', array('fields' => 'slugs'));
        
        if (is_wp_error($selected_authors) || !is_array($selected_authors)) {
            $selected_authors = array();
        }
        
        echo '<div class="dpc-multiple-authors-selector">';
        echo '<p>' . __('Select co-authors (primary author is always included):', 'delucks-seo') . '</p>';
        
        foreach ($users as $user) {
            // Skip the primary author (they're always included)
            if ($user->ID == $post->post_author) {
                continue;
            }
            
            $checked = in_array($user->user_login, $selected_authors) ? 'checked' : '';
            echo '<label style="display: block; margin-bottom: 5px;">';
            echo '<input type="checkbox" name="dpc_coauthors[]" value="' . esc_attr($user->user_login) . '" ' . $checked . '>';
            echo ' ' . esc_html($user->display_name);
            echo '</label>';
        }
        
        echo '</div>';
    }
    
    /**
     * Save multiple authors when post is saved
     */
    public function save_multiple_authors($post_id, $post, $update) {
        // Check nonce
        if (!isset($_POST['dpc_multiple_authors_nonce']) || 
            !wp_verify_nonce($_POST['dpc_multiple_authors_nonce'], 'dpc_save_multiple_authors')) {
            return;
        }
        
        // Check autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        
        // Check permissions
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        
        // Get selected co-authors
        $coauthors = isset($_POST['dpc_coauthors']) ? array_map('sanitize_text_field', $_POST['dpc_coauthors']) : array();
        
        // Always include the primary author
        $primary_author = get_user_by('id', $post->post_author);
        if ($primary_author) {
            $coauthors[] = $primary_author->user_login;
        }
        
        // Remove duplicates
        $coauthors = array_unique($coauthors);
        
        // Save to taxonomy
        wp_set_post_terms($post_id, $coauthors, 'dpc_coauthors', false);
    }

    public function addUserProfileFields($fields){
        $fields['facebook'] 		= 'Facebook';
        $fields['x'] 				= 'X';
        $fields['instagram'] 		= 'Instagram';
        $fields['youtube'] 			= 'Youtube';
        $fields['linkedin'] 		= 'Linkedin';
        $fields['xing'] 			= 'Xing';
        $fields['profile_page'] 	= __('Profile Page', 'delucks-seo');
        $fields['profile_image'] 	= __('Profile image', 'delucks-seo');
        return $fields;
    }


    public function getAuthorAdditionalProfileFields($author){
        $facebook 		= get_the_author_meta( 'facebook', $author );
        $x 		        = get_the_author_meta( 'x', $author );
        $instagram 		= get_the_author_meta( 'instagram', $author );
        $youtube 		= get_the_author_meta( 'youtube', $author );
        $linkedin 		= get_the_author_meta( 'linkedin', $author );
        $xing 			= get_the_author_meta( 'xing', $author );

        if($facebook == '' && $x == '' && $instagram == '' && $youtube == '' && $xing == '' && $linkedin == ''){ return ''; }

        $output  = '	<div class="dpc-social-widget">';
        if($facebook !== ''){
            $output .= '		<a href="' . esc_url($facebook) . '" target="_blank" rel="nofollow" class="single-social social-facebook">';
            $output .= '			<span class="single-social-icon social-icon-facebook">
									<svg version="1.1" id="user_Facebook" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px" viewBox="0 0 32 32" style="enable-background:new 0 0 32 32;" xml:space="preserve"> <g> <path d="M20.2,0c0.9,0,1.7,0,2.6,0.1c0.6,0,1.1,0.1,1.6,0.2l0,5.2c-0.2,0-0.3,0-0.4,0c-0.6,0-1.1,0-1.7,0c-0.4,0-0.8,0-1.3,0 c-1.4,0-2.4,0.6-2.4,2.3c0,1.2-0.1,3.9-0.1,4.1c0.1,0,1.4,0,2.8,0c0.7,0,1.3,0,1.8,0c0.4,0,0.7,0,1.1,0c-0.3,2-0.5,3.9-0.8,5.8 h-4.9L18.4,32h-6l0.1-14.5H7.6l0-5.8h4.9l0-0.4c0-1.2,0-2.3,0-3.5c0-0.7,0.1-1.5,0.2-2.2c0.3-1.8,1.2-3.2,2.6-4.3 C16.7,0.4,18.2,0,19.7,0C19.9,0,20,0,20.2,0z"/> </g> </svg>
								</span>';
            $output .= '		</a>';
        }
        if($x !== ''){
            $output .= '		<a href="' . esc_url($x) . '" target="_blank" rel="nofollow" class="single-social social-x">';
            $output .= '			<span class="single-social-icon social-icon-x">
									<svg version="1.1" id="user_X" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px" viewBox="0 0 32 32" style="enable-background:new 0 0 32 32;" xml:space="preserve"> <g> <path d="M32,6.1c-0.2,0.4-0.5,0.7-0.7,1c-0.7,0.9-1.5,1.6-2.4,2.3l-0.1,0.2c0,1,0,1.9-0.1,2.9c-0.3,2-0.9,4-1.7,5.8 c-0.9,1.9-2.1,3.6-3.6,5.2c-2.5,2.6-5.5,4.3-9,5c-1.2,0.3-2.4,0.4-3.7,0.4c-0.2,0-0.4,0-0.6,0c-3.5,0-6.8-0.9-9.9-2.8L0,26 c0.5,0.1,1,0.1,1.5,0.1c1.7,0,3.4-0.3,5-1c1.1-0.5,2.2-1.1,3.1-1.8c-3.4-0.1-5.5-2.6-6.1-4.5c0.4,0.1,0.8,0.1,1.2,0.1 c0.5,0,1.1-0.1,1.6-0.2l0.1,0c-1.8-0.4-3.3-1.4-4.2-3c-0.7-1.1-1-2.2-0.9-3.5c0.9,0.5,1.9,0.8,2.9,0.8C2.9,12,2,10.7,1.6,9 C1.2,7.3,1.5,5.7,2.4,4.3c3.5,4.2,8,6.5,13.4,6.8c0-0.3-0.1-0.5-0.1-0.7c-0.2-1.5,0.2-3,1-4.3c1.1-1.6,2.5-2.7,4.5-3 C21.6,3.1,22,3,22.3,3c1.7,0,3.2,0.7,4.5,1.9C27,5,27,5.1,27.1,5.1c0,0,0.1,0,0.1,0c1.3-0.3,2.6-0.8,3.8-1.5l0.1,0 c-0.5,1.5-1.4,2.7-2.8,3.6C29.6,7,30.8,6.6,32,6.1z"/> </g> </svg>
								</span>';
            $output .= '		</a>';
        }
        if($instagram !== ''){
            $output .= '		<a href="' . esc_url($instagram) . '" target="_blank" rel="nofollow" class="single-social social-instagram">';
            $output .= '			<span class="single-social-icon social-icon-instagram">
									<svg version="1.1" id="user_Instagram" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px" viewBox="0 0 32 32" style="enable-background:new 0 0 32 32;" xml:space="preserve"> <g> <g> <path d="M24.6,5.6C24.6,5.6,24.6,5.6,24.6,5.6c1.1,0,1.9,0.9,1.9,1.9c0,1.1-0.9,1.9-1.9,1.9c-1.1,0-1.9-0.9-1.9-1.9 C22.7,6.4,23.5,5.6,24.6,5.6z"/> </g> <g> <path d="M31.8,8c0.2,2.5,0.4,14.4-0.3,17.2c-1,3.6-3.4,5.8-7.1,6.4C23,31.9,19.3,32,15.6,32c-3.8,0-7.6-0.1-8.9-0.5 c-3.6-0.9-5.8-3.3-6.4-7c-0.4-2.7-0.5-15.2,0.3-18C1.6,3,4,1,7.6,0.4c1.6-0.3,4.8-0.4,8-0.4c3,0,6,0.1,7.8,0.2 c2.2,0.1,4.2,0.8,5.8,2.4C30.8,4.1,31.6,5.9,31.8,8z M28.7,24c0.5-2.8,0.5-13.1,0.2-15.7c-0.3-2.8-2-4.7-4.8-5.1 c-1.4-0.2-4.7-0.3-8-0.3c-3.2,0-6.4,0.1-7.8,0.2C5.6,3.5,3.7,5.2,3.3,8c-0.5,2.9-0.5,13.9-0.1,16.1c0.4,2.3,1.7,3.9,3.9,4.5 c1.2,0.3,5,0.5,8.6,0.5c3.4,0,6.7-0.1,7.9-0.2C26.4,28.6,28.3,26.8,28.7,24"/> </g> <g> <path d="M16.1,7.8c4.5,0,8.2,3.7,8.1,8.2c0,4.5-3.7,8.2-8.3,8.2c-4.5,0-8.2-3.7-8.1-8.2C7.8,11.5,11.5,7.8,16.1,7.8z M15.9,21.3 c2.9,0,5.3-2.3,5.3-5.3c0-2.9-2.3-5.3-5.2-5.4c0,0,0,0,0,0c-2.9,0-5.3,2.3-5.3,5.3C10.6,18.9,13,21.3,15.9,21.3 C15.9,21.3,15.9,21.3,15.9,21.3"/> </g> </g> </svg>
								</span>';
            $output .= '		</a>';
        }
        if($youtube !== ''){
            $output .= '		<a href="' . esc_url($youtube) . '" target="_blank" rel="nofollow" class="single-social social-youtube">';
            $output .= '			<span class="single-social-icon social-icon-youtube">
									<svg version="1.1" id="user_Youtube" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px" 	 viewBox="0 0 32 32" style="enable-background:new 0 0 32 32;" xml:space="preserve"> <g> 	<path d="M31.2,7.7c1.1,3,1.1,14-0.3,16.9c-0.4,0.8-1,1.3-1.7,1.8c-1.1,0.6-7.3,0.8-13.5,0.8C10,27.2,4.5,27,3.2,26.6 		c-1.2-0.4-2-1.2-2.4-2.4C-0.3,21.3-0.5,9,1.6,6.6c0.7-0.8,1.6-1.3,2.7-1.4c2.5-0.3,7.2-0.4,11.9-0.4C22,4.8,27.7,5,28.8,5.4 		C29.9,5.8,30.8,6.6,31.2,7.7z M12,20.8c3.3-1.7,6.6-3.4,10-5.2c-3.3-1.7-6.6-3.5-9.9-5.2C12.1,13.9,12.1,17.4,12,20.8"/> </g> </svg>
								</span>';
            $output .= '		</a>';
        }
        if($linkedin !== ''){
            $output .= '		<a href="' . esc_url($linkedin) . '" target="_blank" rel="nofollow" class="single-social social-linkedin">';
            $output .= '			<span class="single-social-icon social-icon-linkedin">
									<svg version="1.1" id="user_linkedin" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px" viewBox="0 0 32 32" style="enable-background:new 0 0 32 32;" xml:space="preserve"> <g> <g> <path d="M3.9,0C6,0,7.7,1.7,7.7,3.9C7.7,6,6,7.7,3.8,7.7C1.7,7.7,0,6,0,3.9S1.8,0,3.9,0z"/> </g> <g> <polygon points="7.2,10.6 7,32 0.3,32 0.5,10.6 		"/> </g> <g> <path d="M24.1,10.1c6.7,0,7.9,4.4,7.9,10.2L31.9,32h-6.6l0.1-10.4c0-2.5,0-5.7-3.4-5.7c-3.5,0-4,2.7-4,5.5L17.8,32h-6.7l0.2-21.4 h6.4l0,2.9h0.1C18.7,11.9,20.8,10.1,24.1,10.1z"/> </g> </g> </svg>
								</span>';
            $output .= '		</a>';
        }
        if($xing !== ''){
            $output .= '		<a href="' . esc_url($xing) . '" target="_blank" rel="nofollow" class="single-social social-xing">';
            $output .= '			<span class="single-social-icon social-icon-xing">
									<svg version="1.1" id="user_Xing" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px" viewBox="0 0 32 32" style="enable-background:new 0 0 32 32;" xml:space="preserve"> <g> <path d="M31,0h-7.5L12.4,19.5L19.6,32h7.5l-7.2-12.5L31,0z"/> <path d="M9.3,6h-7l4.1,7.2L1,22h7l5.4-8.8L9.3,6z"/> </g> </svg>
								</span>';
            $output .= '		</a>';
        }

        $output .= '	</div>';

        return $output;
    }
    
    /**
     * Get author box HTML for multiple authors
     */
    public function get_author_box($args = array()) {
        // Prevent duplicate author boxes if theme already provides one
        if ($this->theme_has_author_box()) {
            return '';
        }
        
        $defaults = array(
            'post_id' => get_the_ID(),
            'layout' => 'image-left',
            'background_color' => '',
            'font_color' => '',
            'show_social' => true,
            'show_bio' => true,
            'show_avatar' => true,
            'author_id' => 0 // For backward compatibility - single author ID
        );
        
        $args = wp_parse_args($args, $defaults);
        
        // If author_id is provided, use single author mode (backward compatibility)
        if ($args['author_id'] > 0) {
            $author = get_user_by('id', $args['author_id']);
            $authors = $author ? array($author) : array();
        } else {
            // Get multiple authors for the post
            $authors = $this->get_post_authors($args['post_id']);
        }
        
        if (empty($authors) || !is_array($authors)) {
            return '';
        }
        
        // Filter out non-existent authors
        $authors = array_filter($authors, function($author) {
            return $author && is_object($author);
        });
        
        if (empty($authors)) {
            return '';
        }
        
        // Prepare styles
        $style = '';
        if ($args['background_color']) {
            $style .= 'background-color: ' . esc_attr($args['background_color']) . ';';
        }
        if ($args['font_color']) {
            $style .= 'color: ' . esc_attr($args['font_color']) . ';';
        }
        
        // Prepare CSS classes
        $classes = array('dpc-author-box');
        $classes[] = 'dpc-author-box-' . sanitize_html_class($args['layout']);
        $classes[] = 'dpc-author-box-' . count($authors) . '-authors';
        
        $output = '<div class="' . esc_attr(implode(' ', $classes)) . '" style="' . esc_attr($style) . '">';
        
        foreach ($authors as $author) {
            $output .= $this->get_single_author_html($author, $args);
        }
        
        $output .= '</div>';
        
        return $output;
    }
    
    /**
     * Get authors for a post - BOTH from taxonomy and primary author
     * Returns authors in chronological order: primary author first, then co-authors
     * 
     * @param int $post_id Post ID
     * @return array Array of WP_User objects
     */
    public function get_post_authors($post_id) {
        $authors = array();
        $post = get_post($post_id);
        
        if (!$post) {
            return array();
        }
        
        // Always include the primary author FIRST (chronological order)
        $primary_author = get_user_by('id', $post->post_author);
        if ($primary_author) {
            $authors[$post->post_author] = $primary_author;
        }
        
        // Get co-authors from taxonomy (these come after primary author)
        $coauthor_terms = wp_get_post_terms($post_id, 'dpc_coauthors');
        
        if (!empty($coauthor_terms) && !is_wp_error($coauthor_terms)) {
            foreach ($coauthor_terms as $term) {
                // Get user ID from term description
                $user_id = intval($term->description);
                if ($user_id > 0) {
                    $user = get_user_by('id', $user_id);
                    if ($user && !isset($authors[$user->ID])) {
                        // Only add if not already added (primary author might be in taxonomy too)
                        $authors[$user->ID] = $user;
                    }
                } else {
                    // Fallback to login/slug for backward compatibility
                    $user = get_user_by('login', $term->slug);
                    if ($user && !isset($authors[$user->ID])) {
                        $authors[$user->ID] = $user;
                    }
                }
            }
        }
        
        // Ensure primary author is first, then others in order they were added
        $ordered_authors = array();
        
        // Primary author first
        if (isset($authors[$post->post_author])) {
            $ordered_authors[] = $authors[$post->post_author];
            unset($authors[$post->post_author]);
        }
        
        // Then add remaining co-authors in the order they appear
        foreach ($authors as $author) {
            $ordered_authors[] = $author;
        }
        
        return $ordered_authors;
    }
    
    /**
     * Get HTML for a single author
     */
    private function get_single_author_html($author, $args) {
        if (!$author || !is_object($author)) {
            return '';
        }
        
        // Use profile_image meta field first, fallback to Gravatar
        $avatar = '';
        if ($args['show_avatar']) {
            // Check if profile_image meta field exists
            $profile_image = get_the_author_meta('profile_image', $author->ID);
            
            if (!empty($profile_image)) {
                // Use profile_image meta field
                $avatar_alt = sprintf(__('Avatar of %s', 'delucks-seo'), esc_attr($author->display_name));
                $avatar = '<img src="' . esc_url($profile_image) . '" alt="' . esc_attr($avatar_alt) . '" class="avatar avatar-100 photo" width="100" height="100" />';
            } else {
                // Fallback to Gravatar
                $avatar = get_avatar($author->ID, 100);
            }
        }
        $bio = $args['show_bio'] ? get_the_author_meta('description', $author->ID) : '';
        $social = $args['show_social'] ? $this->getAuthorAdditionalProfileFields($author->ID) : '';
        
        $classes = array('dpc-single-author');
        $classes[] = 'dpc-author-' . sanitize_html_class($args['layout']);
        
        $output = '<div class="' . esc_attr(implode(' ', $classes)) . '">';
        
        if ($args['layout'] === 'image-left' || $args['layout'] === 'image-right') {
            $output .= '<div class="dpc-author-container">';
            
            if ($args['layout'] === 'image-left' && $avatar) {
                $output .= '<div class="dpc-author-avatar">' . $avatar . '</div>';
            }
            
            $output .= '<div class="dpc-author-content">';
            $output .= '<h3 class="dpc-author-name">' . esc_html($author->display_name) . '</h3>';
            
            if ($bio) {
                $output .= '<div class="dpc-author-bio">' . wpautop(wp_kses_post($bio)) . '</div>';
            }
            
            if ($social) {
                $output .= '<div class="dpc-author-social">' . $social . '</div>';
            }
            
            $output .= '</div>'; // .dpc-author-content
            
            if ($args['layout'] === 'image-right' && $avatar) {
                $output .= '<div class="dpc-author-avatar">' . $avatar . '</div>';
            }
            
            $output .= '</div>'; // .dpc-author-container
        } else {
            // Image top layout
            if ($avatar) {
                $output .= '<div class="dpc-author-avatar">' . $avatar . '</div>';
            }
            
            $output .= '<div class="dpc-author-content">';
            $output .= '<h3 class="dpc-author-name">' . esc_html($author->display_name) . '</h3>';
            
            if ($bio) {
                $output .= '<div class="dpc-author-bio">' . wpautop(wp_kses_post($bio)) . '</div>';
            }
            
            if ($social) {
                $output .= '<div class="dpc-author-social">' . $social . '</div>';
            }
            
            $output .= '</div>'; // .dpc-author-content
        }
        
        $output .= '</div>'; // .dpc-single-author
        
        return $output;
    }


    function author_social_shortcode($atts = array()){
        $defaults = array(
            'id' => 0, // Default to 0, which means "use post authors"
            'layout' => 'image-left',
            'background' => '',
            'color' => '',
            'show_social' => 'true',
            'show_bio' => 'true',
            'show_avatar' => 'true',
            'post_id' => get_the_ID()
        );
        
        $attributes = shortcode_atts($defaults, $atts);
        
        // Convert string values to appropriate types
        $author_id = absint($attributes['id']);
        $post_id = $attributes['post_id'] ? absint($attributes['post_id']) : get_the_ID();
        
        // Check if webseide theme is active and shortcode is called with id parameter
        // In this case, theme expects only social links, not full author box
        $current_theme = get_template();
        if (in_array($current_theme, array('webseide')) && $author_id > 0) {
            // Theme is calling this to get social links only (it provides its own author box)
            // Return only social links to avoid duplicate author boxes
            return $this->getAuthorAdditionalProfileFields($author_id);
        }
        
        // Build args for get_author_box
        $args = array(
            'layout' => sanitize_text_field($attributes['layout']),
            'background_color' => sanitize_hex_color($attributes['background']),
            'font_color' => sanitize_hex_color($attributes['color']),
            'show_social' => filter_var($attributes['show_social'], FILTER_VALIDATE_BOOLEAN),
            'show_bio' => filter_var($attributes['show_bio'], FILTER_VALIDATE_BOOLEAN),
            'show_avatar' => filter_var($attributes['show_avatar'], FILTER_VALIDATE_BOOLEAN),
            'post_id' => $post_id
        );
        
        // If author_id is provided, use single author mode (backward compatibility)
        if ($author_id > 0) {
            $args['author_id'] = $author_id;
        }
        
        return $this->get_author_box($args);
    }


    function printAuthorSchema() {

        // Only output on author pages
        if (!is_author()) {
            return;
        }
        
        $user_schema = null;

        if (is_object($author = get_user_by('slug', get_query_var('author_name')))) {
            $full_name = ($author->first_name && $author->last_name ? "$author->first_name $author->last_name" : NULL);
            $author_url = get_author_posts_url($author->ID, $author->user_nicename);
            $user_schema = [
                "@context" => "https://schema.org",
                "@type" => "Person",
                "name" => ($full_name ? $full_name : $author->display_name),
                "alternateName" => $author->user_nicename,
                "identifier" => md5($author->ID),
                "url" => $author_url,
                "mainEntityOfPage" => [
                    "@type" => "WebPage",
                    "@id" => $author_url,
                ],
            ];
        }

        if ($user_schema && !empty($user_schema)) {
            echo '<script type="application/ld+json">';
            echo wp_json_encode($user_schema);
            echo '</script>';
        }
    }

    public function render_author_box_block($attributes, $content) {
        // Build args for get_author_box
        $args = array(
            'layout' => !empty($attributes['layout']) ? sanitize_text_field($attributes['layout']) : 'image-left',
            'background_color' => !empty($attributes['backgroundColor']) ? sanitize_hex_color($attributes['backgroundColor']) : '',
            'font_color' => !empty($attributes['textColor']) ? sanitize_hex_color($attributes['textColor']) : '',
            'show_social' => isset($attributes['showSocial']) ? (bool) $attributes['showSocial'] : true,
            'show_bio' => isset($attributes['showBio']) ? (bool) $attributes['showBio'] : true,
            'show_avatar' => isset($attributes['showAvatar']) ? (bool) $attributes['showAvatar'] : true,
            'post_id' => !empty($attributes['postId']) ? absint($attributes['postId']) : get_the_ID()
        );
        
        // If authorId is provided, use single author mode
        if (!empty($attributes['authorId'])) {
            $args['author_id'] = absint($attributes['authorId']);
        }
        
        return $this->get_author_box($args);
    }

    /**
     * Enqueue frontend styles for shortcode and block
     */
    public function enqueue_frontend_assets()
    {
        // Only enqueue if shortcode is present or block exists on the page
        if (!is_singular()) {
            return;
        }

        // Check if shortcode exists on the page
        global $post;
        $shortcode_present = has_shortcode($post->post_content, 'dpc_author')
            || has_shortcode($post->post_content, 'author_social')
            || has_shortcode($post->post_content, 'dpc_author_social');

        // Check if Gutenberg block exists on the page
        $block_present = function_exists('has_block') && has_block('dpc-author/block', $post);

        if (!$shortcode_present && !$block_present) {
            return;
        }

        wp_enqueue_style(
            'dpc-author-frontend-css',
            plugins_url('assets/css/frontend.css', __FILE__),
            array(),
            DPC_VERSION
        );
    }

    private function theme_has_author_box() {
        /**
         * Allow themes to signal that they already output an author box
         * Also automatically detect webseide theme
         */
        $theme_has_box = apply_filters('dpc_theme_has_author_box', false);
        
        // Automatically detect webseide theme
        $current_theme = get_template();
        if (in_array($current_theme, array('webseide'))) {
            $theme_has_box = true;
        }
        
        return $theme_has_box;
    }


    function initXMLText() {
		esc_html__( 'Use it as a widget', 'delucks-seo' );
		esc_html__( 'PHP', 'delucks-seo' );
		esc_html__( 'Shortcode', 'delucks-seo' );
		esc_html__( 'Deactivated', 'delucks-seo' );
		esc_html__( 'Activated', 'delucks-seo' );
		esc_html__( 'This module gives your Wordpress extra functionalities and settings for authors.', 'delucks-seo' );
		esc_html__( 'Author settings', 'delucks-seo' );
	}
}


if(!function_exists('dpc_author_social')){
    function dpc_author(){
        if(shortcode_exists('dpc_author_social')){
            return do_shortcode('[dpc_author_social]');
        }
    }
}
