<?php
/**
 * Admin-facing functionality: dashboard menu + tabbed Settings page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kinda_SEO_Manager_Admin {

	/**
	 * Top-level menu slug.
	 */
	const MENU_SLUG = 'kinda-seo-manager';

	/**
	 * Registers the plugin's admin menu.
	 */
	public function register_admin_menu() {

		// Top-level "Kinda SEO" menu item, pointing directly to the Configuration page.
		add_menu_page(
			__( 'Kinda SEO Manager', 'kinda-seo-manager' ),
			__( 'Kinda SEO', 'kinda-seo-manager' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_config_page' ),
			'dashicons-search',
			80
		);

		// Configuration submenu.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Kinda SEO Manager - Configuration', 'kinda-seo-manager' ),
			__( 'Configuration', 'kinda-seo-manager' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_config_page' )
		);

		// Magic Integration submenu.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Kinda SEO Manager - Magic Integration', 'kinda-seo-manager' ),
			__( 'Magic Integration', 'kinda-seo-manager' ),
			'manage_options',
			self::MENU_SLUG . '-magic',
			array( $this, 'render_magic_page' )
		);
	}

	/**
	 * Renders the Configuration page.
	 */
	public function render_config_page() {
		include KINDA_SEO_MANAGER_PLUGIN_DIR . 'admin/partials/config-page.php';
	}

	/**
	 * Registers settings, sections, and fields via the Settings API.
	 */
	public function register_settings() {

		/* ---------------- Configuration page settings ---------------- */
		register_setting( 'kinda_seo_config_group', 'kinda_seo_config_settings', array( $this, 'sanitize_config_settings' ) );

		add_settings_section(
			'kinda_seo_config_section',
			__( 'API Configuration', 'kinda-seo-manager' ),
			function () {
				echo '<p>' . esc_html__( 'Configure your API connection token to enable advanced metadata optimizations.', 'kinda-seo-manager' ) . '</p>';
			},
			'kinda_seo_config_page'
		);

		add_settings_field(
			'token',
			__( 'Token', 'kinda-seo-manager' ),
			array( $this, 'field_token' ),
			'kinda_seo_config_page',
			'kinda_seo_config_section'
		);
	}

	/* ======================= Sanitizers & Fields ======================= */

	public function sanitize_config_settings( $input ) {
		$output    = array();
		$raw_token = isset( $input['token'] ) ? sanitize_text_field( trim( $input['token'] ) ) : '';
		if ( ! empty( $raw_token ) && ! self::is_valid_api_token( $raw_token ) ) {
			add_settings_error(
				'kinda_seo_config_settings',
				'invalid_token_format',
				__( 'Invalid API token format. Tokens must contain only alphanumeric characters, underscores, or hyphens.', 'kinda-seo-manager' )
			);
			$raw_token = '';
		}
		$output['token'] = $raw_token;

		$raw_url = isset( $input['api_url'] ) ? esc_url_raw( trim( $input['api_url'] ) ) : '';
		if ( ! empty( $raw_url ) && ! self::is_allowed_api_url( $raw_url ) ) {
			add_settings_error(
				'kinda_seo_config_settings',
				'invalid_api_url',
				__( 'API URL must belong to the authorized SEOkinda service domain (api.seokinda.com).', 'kinda-seo-manager' )
			);
			$raw_url = 'https://api.seokinda.com/api';
		}
		$output['api_url'] = $raw_url;
		return $output;
	}

	public function field_token() {
		$options = get_option( 'kinda_seo_config_settings', array() );
		$value   = isset( $options['token'] ) ? $options['token'] : '';
		printf(
			'<input type="text" class="regular-text" name="kinda_seo_config_settings[token]" value="%s" placeholder="%s" />',
			esc_attr( $value ),
			esc_attr__( 'Enter your API token here...', 'kinda-seo-manager' )
		);
	}

	/**
	 * Loads admin CSS and JS only on this plugin's screens.
	 */
	public function enqueue_admin_assets( $hook ) {
		$is_plugin_screen = ( strpos( $hook, self::MENU_SLUG ) !== false );
		
		// Enqueue Yoast hiding CSS cleanly on post editor screens without raw echo <style>
		$screen = get_current_screen();
		if ( $screen && ( 'post' === $screen->base || 'edit' === $screen->base ) ) {
			$post_id = get_the_ID();
			if ( $post_id ) {
				$has_title = get_post_meta( $post_id, '_kinda_seo_title', true );
				$has_desc  = get_post_meta( $post_id, '_kinda_seo_desc', true );

				if ( ! empty( $has_title ) || ! empty( $has_desc ) ) {
					wp_register_style( 'kinda-seo-yoast-hide', false, array(), KINDA_SEO_MANAGER_VERSION );
					wp_enqueue_style( 'kinda-seo-yoast-hide' );
					$custom_css = '#wpseo_meta, .yoast-sidebar-trigger, button[aria-label="Yoast SEO"], .edit-post-header-sidebar__panel-tab[data-sidebar="yoast-sidebar"], .yoast-sidebar, #wpseo-sidebar { display: none !important; }';
					wp_add_inline_style( 'kinda-seo-yoast-hide', $custom_css );
				}
			}
		}

		if ( ! $is_plugin_screen ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( 'kinda-seo-admin-css', KINDA_SEO_MANAGER_PLUGIN_URL . 'assets/css/admin.css', array(), KINDA_SEO_MANAGER_VERSION );
		wp_enqueue_style( 'kinda-seo-admin-meta-css', KINDA_SEO_MANAGER_PLUGIN_URL . 'assets/css/admin-kinda-seo.css', array(), KINDA_SEO_MANAGER_VERSION );
		wp_enqueue_script( 'kinda-seo-admin-meta-js', KINDA_SEO_MANAGER_PLUGIN_URL . 'assets/js/admin-kinda-seo.js', array( 'jquery' ), KINDA_SEO_MANAGER_VERSION, true );
		wp_enqueue_style( 'dashicons' );

		// Localize script data for Magic Integration and Ajax calls
		$blog_ideas = get_option( 'kinda_seo_blog_ideas', array() );
		$new_pages  = get_option( 'kinda_seo_new_pages', array() );

		wp_localize_script( 'kinda-seo-admin-meta-js', 'kindaSeoAdminData', array(
			'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
			'imageAltNonce' => wp_create_nonce( 'kinda_seo_update_image_alt_action' ),
			'blogIdeasData' => is_array( $blog_ideas ) ? $blog_ideas : array(),
			'newPagesData'  => is_array( $new_pages ) ? $new_pages : array(),
		) );
	}

	/**
	 * Adds a "Configuration" quick link next to Activate/Deactivate on the Plugins page.
	 */
	public function add_settings_action_link( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ),
			esc_html__( 'Configuration', 'kinda-seo-manager' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Outputs the SEOkinda brand progress loader overlay modal in admin footer.
	 */
	public function render_admin_loader() {
		$screen = get_current_screen();
		if ( ! $screen || strpos( $screen->id, self::MENU_SLUG ) === false ) {
			return;
		}
		include KINDA_SEO_MANAGER_PLUGIN_DIR . 'admin/partials/loader-overlay.php';
	}

	/**
	 * Returns the plugin database table name.
	 */
	public static function get_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'kinda_seo_applicable_data';
	}

	/**
	 * Helper method to extract image alts from stored row page data.
	 */
	public static function extract_image_alts( $row, $pd ) {
		$items = array();

		// 1. Direct structured images array from testing-data-for-plugins or image-alt API
		if ( isset( $pd['images'] ) && is_array( $pd['images'] ) && ! empty( $pd['images'] ) ) {
			foreach ( $pd['images'] as $img ) {
				if ( ! is_array( $img ) ) continue;
				$src           = isset( $img['src'] ) ? trim( $img['src'] ) : ( isset( $img['image_src'] ) ? trim( $img['image_src'] ) : ( isset( $img['image_url'] ) ? trim( $img['image_url'] ) : '' ) );
				$ai_suggestion = isset( $img['ai_suggestion'] ) ? trim( $img['ai_suggestion'] ) : ( isset( $img['ai_alt_recommendation'] ) ? trim( $img['ai_alt_recommendation'] ) : ( isset( $img['alt'] ) ? trim( $img['alt'] ) : '' ) );
				$current_alt   = isset( $img['current_alt'] ) ? trim( $img['current_alt'] ) : '';
				$is_missing    = ! empty( $img['is_missing'] );

				if ( ! empty( $src ) || ! empty( $ai_suggestion ) ) {
					$items[] = array(
						'image_url'     => $src,
						'alt_text'      => $ai_suggestion,
						'ai_suggestion' => $ai_suggestion,
						'current_alt'   => $current_alt,
						'is_missing'    => $is_missing,
					);
				}
			}
			if ( ! empty( $items ) ) {
				return $items;
			}
		}

		// 2. Structured image_alt_tags JSON or delimited string fallback
		$raw_alts = isset( $pd['image_alt_tags'] ) ? $pd['image_alt_tags'] : '';
		if ( is_string( $raw_alts ) && ! empty( $raw_alts ) ) {
			$decoded = json_decode( $raw_alts, true );
			if ( is_array( $decoded ) ) {
				$raw_alts = $decoded;
			}
		}

		if ( is_array( $raw_alts ) && ! empty( $raw_alts ) ) {
			foreach ( $raw_alts as $k => $v ) {
				if ( is_array( $v ) ) {
					$src           = isset( $v['src'] ) ? trim( $v['src'] ) : ( isset( $v['image_url'] ) ? trim( $v['image_url'] ) : '' );
					$ai_suggestion = isset( $v['ai_suggestion'] ) ? trim( $v['ai_suggestion'] ) : ( isset( $v['alt'] ) ? trim( $v['alt'] ) : ( isset( $v['alt_text'] ) ? trim( $v['alt_text'] ) : '' ) );
					$current_alt   = isset( $v['current_alt'] ) ? trim( $v['current_alt'] ) : '';
					$is_missing    = ! empty( $v['is_missing'] );

					if ( ! empty( $src ) ) {
						$items[] = array(
							'image_url'     => $src,
							'alt_text'      => $ai_suggestion,
							'ai_suggestion' => $ai_suggestion,
							'current_alt'   => $current_alt,
							'is_missing'    => $is_missing,
						);
					}
				} elseif ( is_string( $v ) && is_string( $k ) && ( filter_var( $k, FILTER_VALIDATE_URL ) || strpos( $k, '/' ) !== false ) ) {
					$items[] = array(
						'image_url'     => $k,
						'alt_text'      => $v,
						'ai_suggestion' => $v,
						'current_alt'   => '',
						'is_missing'    => false,
					);
				}
			}
		} elseif ( is_string( $raw_alts ) && ! empty( trim( $raw_alts ) ) ) {
			$lines = preg_split( '/\r\n|\r|\n/', trim( $raw_alts ) );
			foreach ( $lines as $line ) {
				$line = trim( $line );
				if ( empty( $line ) ) continue;

				if ( preg_match( '/^(https?:\/\/[^\s:]+)\s*[:\->|]\s*(.+)$/i', $line, $matches ) ) {
					$items[] = array(
						'image_url'     => trim( $matches[1] ),
						'alt_text'      => trim( $matches[2] ),
						'ai_suggestion' => trim( $matches[2] ),
						'current_alt'   => '',
						'is_missing'    => false,
					);
				} elseif ( preg_match( '/^([^:]+\.(?:jpg|jpeg|png|webp|gif|svg))\s*[:\->|]\s*(.+)$/i', $line, $matches ) ) {
					$items[] = array(
						'image_url'     => trim( $matches[1] ),
						'alt_text'      => trim( $matches[2] ),
						'ai_suggestion' => trim( $matches[2] ),
						'current_alt'   => '',
						'is_missing'    => false,
					);
				}
			}
		}

		return $items;
	}

	/**
	 * Notifies backend API about applied status for a page, blog, or new page.
	 */
	public function notify_backend_status( $type, $item_id, $url = '' ) {
		// Validate parameters
		$allowed_types = array( 'page', 'blog', 'new_page', 'image_alt' );
		if ( ! in_array( $type, $allowed_types, true ) ) {
			return;
		}

		$config_options = get_option( 'kinda_seo_config_settings', array() );
		$token          = isset( $config_options['token'] ) && ! empty( trim( $config_options['token'] ) ) ? trim( $config_options['token'] ) : '';
		if ( empty( $token ) || ! self::is_valid_api_token( $token ) ) {
			return;
		}

		$api_url = ! empty( $config_options['api_url'] ) ? trim( $config_options['api_url'] ) : ( defined( 'KINDA_SEO_API_URL' ) ? KINDA_SEO_API_URL : 'https://api.seokinda.com/api' );
		if ( ! self::is_allowed_api_url( $api_url ) ) {
			return;
		}

		$status_endpoint = esc_url_raw( rtrim( $api_url, '/' ) . '/public/plugin/update-status' );

		wp_remote_post( $status_endpoint, array(
			'timeout'   => 5,
			'blocking'  => false, // Non-blocking async fire & forget
			'headers'   => array(
				'Content-Type'     => 'application/json',
				'X-Plugin-Token'   => $token,
				'X-WordPress-Site' => home_url(),
				'X-Plugin-Version' => defined( 'KINDA_SEO_MANAGER_VERSION' ) ? KINDA_SEO_MANAGER_VERSION : '1.0.0',
				'User-Agent'       => 'WordPress/Kinda-SEO-Manager; ' . home_url(),
			),
			'body'      => wp_json_encode( array(
				'token'      => $token,
				'type'       => sanitize_key( $type ),
				'id'         => is_numeric( $item_id ) ? intval( $item_id ) : sanitize_text_field( $item_id ),
				'url'        => esc_url_raw( $url ),
				'site_url'   => home_url(),
				'is_applied' => true,
			) ),
		) );
	}

	/**
	 * Automatically fetches and updates the latest fresh data from the SEO API.
	 *
	 * @param bool $force Whether to bypass the short-term rate limit lock.
	 * @return array Result containing success status and stats.
	 */
	public function sync_fresh_api_data( $force = false ) {
		// 1. Fetch saved token & api_url
		$config_options = get_option( 'kinda_seo_config_settings', array() );
		$token          = isset( $config_options['token'] ) && ! empty( trim( $config_options['token'] ) ) ? trim( $config_options['token'] ) : '';
		$api_url        = ! empty( $config_options['api_url'] ) ? trim( $config_options['api_url'] ) : ( defined( 'KINDA_SEO_API_URL' ) ? KINDA_SEO_API_URL : 'https://api.seokinda.com/api' );
		$api_url        = rtrim( $api_url, '/' );

		if ( empty( $token ) || ! self::is_valid_api_token( $token ) ) {
			return array( 'success' => false, 'error' => 'token_missing' );
		}

		if ( ! self::is_allowed_api_url( $api_url ) ) {
			return array( 'success' => false, 'error' => 'invalid_api_url' );
		}

		// Rate limiting: prevent hitting API more than once every 15 seconds per site unless forced
		$lock_key = 'kinda_seo_sync_lock_' . md5( $token );
		if ( ! $force && get_transient( $lock_key ) ) {
			return array( 'success' => true, 'throttled' => true );
		}
		set_transient( $lock_key, 1, 15 );

		// 2. Perform API request using robust fetcher
		$endpoint = esc_url_raw( $api_url . '/public/plugin/testing-data-for-plugins?token=' . $token );
		$res      = $this->fetch_api_data( $endpoint, $token );

		if ( ! $res['success'] ) {
			// Fallback to standard endpoint
			$endpoint = esc_url_raw( $api_url . '/public/plugin/seo-data?token=' . $token );
			$res      = $this->fetch_api_data( $endpoint, $token );
		}

		if ( ! $res['success'] ) {
			return array( 'success' => false, 'error' => $res['error'] );
		}

		$response_body = $res['body'];
		$data          = json_decode( $response_body, true );

		if ( ! is_array( $data ) || ( isset( $data['success'] ) && false === $data['success'] ) ) {
			return array( 'success' => false, 'error' => 'invalid_data' );
		}

		// Fetch dedicated image-alt audit endpoint if available to ensure full images array is attached
		$image_alt_api_map = array();
		$img_endpoint      = esc_url_raw( $api_url . '/seo-audit/image-alt?page=1&limit=200' );
		$img_res           = $this->fetch_api_data( $img_endpoint, $token );
		if ( $img_res['success'] ) {
			$img_data = json_decode( $img_res['body'], true );
			if ( is_array( $img_data ) && ! empty( $img_data['data'] ) && is_array( $img_data['data'] ) ) {
				foreach ( $img_data['data'] as $idp ) {
					if ( ! empty( $idp['url'] ) ) {
						$n_url = self::normalize_url( $idp['url'] );
						if ( $n_url ) {
							$image_alt_api_map[ $n_url ] = $idp;
						}
					}
				}
			}
		}

		if ( empty( $data['pages'] ) && empty( $data['blog_ideas'] ) && empty( $data['new_pages'] ) ) {
			return array( 'success' => false, 'error' => 'empty_data' );
		}

		// 3. Save to database
		global $wpdb;
		$table_name = self::get_table_name();
		$inserted   = 0;
		$updated    = 0;

		if ( ! empty( $data['pages'] ) && is_array( $data['pages'] ) ) {
			foreach ( $data['pages'] as $page ) {
				$tool_id     = intval( $page['id'] );
				$url         = esc_url_raw( $page['url'] );
				$title       = sanitize_text_field( $page['meta_title'] );
				$description = sanitize_textarea_field( $page['meta_description'] );
				$schema_code = isset( $page['schema_markup'] ) ? $page['schema_markup'] : '';

				// Merge full image alt records if found in image-alt API
				$n_url = self::normalize_url( $url );
				if ( isset( $image_alt_api_map[ $n_url ] ) ) {
					$map_item = $image_alt_api_map[ $n_url ];
					if ( ! empty( $map_item['images'] ) && is_array( $map_item['images'] ) ) {
						$page['images']       = $map_item['images'];
						$page['total_images'] = isset( $map_item['total_images'] ) ? intval( $map_item['total_images'] ) : count( $map_item['images'] );
						$page['missing_alt']  = isset( $map_item['missing_alt'] ) ? intval( $map_item['missing_alt'] ) : 0;
						if ( ! empty( $map_item['tips'] ) ) {
							$page['tips'] = $map_item['tips'];
						}
					}
				}

				$page_data = wp_json_encode( $page );
				$existing  = $wpdb->get_row( $wpdb->prepare( "SELECT id, is_applied FROM $table_name WHERE tool_id = %d OR url = %s", $tool_id, $url ) );

				if ( $existing ) {
					$wpdb->update(
						$table_name,
						array(
							'url'         => $url,
							'title'       => $title,
							'description' => $description,
							'schema'      => $schema_code,
							'page_data'   => $page_data,
							'is_applied'  => $existing->is_applied,
						),
						array( 'id' => $existing->id )
					);
					$updated++;
				} else {
					$wpdb->insert(
						$table_name,
						array(
							'tool_id'     => $tool_id,
							'url'         => $url,
							'title'       => $title,
							'description' => $description,
							'schema'      => $schema_code,
							'page_data'   => $page_data,
							'is_applied'  => '0',
							'created_at'  => current_time( 'mysql' ),
						)
					);
					$inserted++;
				}
			}
		}

		// Store summary and brand level suggestions
		if ( isset( $data['summary'] ) ) {
			update_option( 'kinda_seo_summary', $data['summary'] );
		}
		if ( isset( $data['blog_ideas'] ) ) {
			update_option( 'kinda_seo_blog_ideas', $data['blog_ideas'] );
		}
		if ( isset( $data['new_pages'] ) ) {
			update_option( 'kinda_seo_new_pages', $data['new_pages'] );
		}

		return array(
			'success'  => true,
			'inserted' => $inserted,
			'updated'  => $updated,
		);
	}

	/**
	 * Renders the Magic Integration page.
	 */
	public function render_magic_page() {
		// Ensure database table exists.
		global $wpdb;
		$table_name = self::get_table_name();
		if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table_name ) ) !== $table_name ) {
			require_once KINDA_SEO_MANAGER_PLUGIN_DIR . 'includes/class-kinda-seo-manager-activator.php';
			Kinda_SEO_Manager_Activator::create_database_table();
		}

		// Always automatically load fresh data from SEO API
		$this->sync_fresh_api_data();

		include KINDA_SEO_MANAGER_PLUGIN_DIR . 'admin/partials/magic-page.php';
	}

	/**
	 * Normalizes a URL for robust cross-matching.
	 */
	public static function normalize_url( $url ) {
		if ( empty( $url ) || ! is_string( $url ) ) return '';
		$u = trim( strtolower( $url ) );
		$u = preg_replace( '#^https?://#i', '', $u );
		$u = preg_replace( '#^www\.#i', '', $u );
		$u = rtrim( $u, '/' );
		return $u;
	}

	/**
	 * Handles Magic Integration POST/GET actions.
	 */
	public function handle_magic_actions() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		if ( empty( $action ) ) {
			return;
		}
		if ( 'generate_meta' === $action ) {
			$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'kinda_seo_generate_meta_action' ) ) {
				wp_die( esc_html__( 'Security check failed. Please refresh the page and try again.', 'kinda-seo-manager' ) );
			}

			// 1. Fetch saved token & api_url
			$config_options = get_option( 'kinda_seo_config_settings', array() );
			$token          = isset( $config_options['token'] ) && ! empty( trim( $config_options['token'] ) ) ? trim( $config_options['token'] ) : '';
			$api_url        = ! empty( $config_options['api_url'] ) ? trim( $config_options['api_url'] ) : ( defined( 'KINDA_SEO_API_URL' ) ? KINDA_SEO_API_URL : 'https://api.seokinda.com/api' );
			$api_url        = rtrim( $api_url, '/' );

			if ( empty( $token ) || ! self::is_valid_api_token( $token ) ) {
				wp_safe_redirect( add_query_arg( 'error', 'token_missing', admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic' ) ) );
				exit;
			}

			if ( ! self::is_allowed_api_url( $api_url ) ) {
				wp_safe_redirect( add_query_arg( array( 'error' => 'api_error', 'message' => urlencode( 'Unauthorized API domain.' ) ), admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic' ) ) );
				exit;
			}

			// 2. Perform API request using robust fetcher
			$endpoint = esc_url_raw( $api_url . '/public/plugin/testing-data-for-plugins?token=' . $token );

			$res = $this->fetch_api_data( $endpoint, $token );

			if ( ! $res['success'] ) {
				// Fallback to standard endpoint
				$endpoint = esc_url_raw( $api_url . '/public/plugin/seo-data?token=' . $token );
				$res = $this->fetch_api_data( $endpoint, $token );
			}

			if ( ! $res['success'] ) {
				wp_safe_redirect( add_query_arg( array( 'error' => 'api_error', 'message' => urlencode( $res['error'] ) ), admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic' ) ) );
				exit;
			}

			$response_body = $res['body'];
			$data          = json_decode( $response_body, true );

			if ( ! is_array( $data ) ) {
				wp_safe_redirect( add_query_arg( array( 'error' => 'api_error', 'message' => urlencode( 'Invalid response received from SEO API.' ) ), admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic' ) ) );
				exit;
			}

			if ( isset( $data['success'] ) && false === $data['success'] ) {
				$api_msg = ! empty( $data['message'] ) ? $data['message'] : ( ! empty( $data['error'] ) ? $data['error'] : 'SEO API returned an error.' );
				wp_safe_redirect( add_query_arg( array( 'error' => 'api_error', 'message' => urlencode( $api_msg ) ), admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic' ) ) );
				exit;
			}

			// Fetch dedicated image-alt audit endpoint if available to ensure full images array is attached
			$image_alt_api_map = array();
			$img_endpoint      = esc_url_raw( $api_url . '/seo-audit/image-alt?page=1&limit=200' );
			$img_res           = $this->fetch_api_data( $img_endpoint, $token );
			if ( $img_res['success'] ) {
				$img_data = json_decode( $img_res['body'], true );
				if ( is_array( $img_data ) && ! empty( $img_data['data'] ) && is_array( $img_data['data'] ) ) {
					foreach ( $img_data['data'] as $idp ) {
						if ( ! empty( $idp['url'] ) ) {
							$n_url = self::normalize_url( $idp['url'] );
							if ( $n_url ) {
								$image_alt_api_map[ $n_url ] = $idp;
							}
						}
					}
				}
			}

			if ( empty( $data['pages'] ) && empty( $data['blog_ideas'] ) && empty( $data['new_pages'] ) ) {
				wp_safe_redirect( add_query_arg( 'error', 'empty_data', admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic' ) ) );
				exit;
			}

			// 3. Save to database
			global $wpdb;
			$table_name = self::get_table_name();
			$inserted = 0;
			$updated  = 0;

			if ( ! empty( $data['pages'] ) && is_array( $data['pages'] ) ) {
				foreach ( $data['pages'] as $page ) {
					$tool_id     = intval( $page['id'] );
					$url         = esc_url_raw( $page['url'] );
					$title       = sanitize_text_field( $page['meta_title'] );
					$description = sanitize_textarea_field( $page['meta_description'] );
					$schema_code = isset( $page['schema_markup'] ) ? $page['schema_markup'] : '';

					// Merge full image alt records if found in image-alt API
					$n_url = self::normalize_url( $url );
					if ( isset( $image_alt_api_map[ $n_url ] ) ) {
						$map_item = $image_alt_api_map[ $n_url ];
						if ( ! empty( $map_item['images'] ) && is_array( $map_item['images'] ) ) {
							$page['images']       = $map_item['images'];
							$page['total_images'] = isset( $map_item['total_images'] ) ? intval( $map_item['total_images'] ) : count( $map_item['images'] );
							$page['missing_alt']  = isset( $map_item['missing_alt'] ) ? intval( $map_item['missing_alt'] ) : 0;
							if ( ! empty( $map_item['tips'] ) ) {
								$page['tips'] = $map_item['tips'];
							}
						}
					}

					$page_data = wp_json_encode( $page );

					$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM $table_name WHERE tool_id = %d OR url = %s", $tool_id, $url ) );

					if ( $existing ) {
						$wpdb->update(
							$table_name,
							array(
								'url'         => $url,
								'title'       => $title,
								'description' => $description,
								'schema'      => $schema_code,
								'page_data'   => $page_data,
								'is_applied'  => '0',
							),
							array( 'id' => $existing->id )
						);
						$updated++;
					} else {
						$wpdb->insert(
							$table_name,
							array(
								'tool_id'     => $tool_id,
								'url'         => $url,
								'title'       => $title,
								'description' => $description,
								'schema'      => $schema_code,
								'page_data'   => $page_data,
								'is_applied'  => '0',
								'created_at'  => current_time( 'mysql' ),
							)
						);
						$inserted++;
					}
				}
			}

			// Store summary and brand level suggestions
			if ( isset( $data['summary'] ) ) {
				update_option( 'kinda_seo_summary', $data['summary'] );
			}
			if ( isset( $data['blog_ideas'] ) ) {
				update_option( 'kinda_seo_blog_ideas', $data['blog_ideas'] );
			}
			if ( isset( $data['new_pages'] ) ) {
				update_option( 'kinda_seo_new_pages', $data['new_pages'] );
			}

			wp_safe_redirect( add_query_arg( array( 'success' => 'meta_generated', 'inserted' => $inserted, 'updated' => $updated ), admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic' ) ) );
			exit;
		}

		if ( 'create_suggested_post' === $action ) {
			$nonce = isset( $_POST['kinda_seo_create_post_nonce'] ) ? sanitize_key( wp_unslash( $_POST['kinda_seo_create_post_nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'kinda_seo_create_post_action' ) ) {
				wp_die( esc_html__( 'Security check failed. Please refresh the page and try again.', 'kinda-seo-manager' ) );
			}

			$post_type    = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'post';
			$post_title   = isset( $_POST['post_title'] ) ? sanitize_text_field( wp_unslash( $_POST['post_title'] ) ) : '';
			$post_slug    = isset( $_POST['post_slug'] ) ? sanitize_title( wp_unslash( $_POST['post_slug'] ) ) : '';
			$post_content = isset( $_POST['post_content'] ) ? wp_kses_post( wp_unslash( $_POST['post_content'] ) ) : '';
			$post_status  = isset( $_POST['post_status'] ) ? sanitize_key( wp_unslash( $_POST['post_status'] ) ) : 'draft';
			$item_id      = isset( $_POST['item_id'] ) ? intval( $_POST['item_id'] ) : 0;
			$item_type    = isset( $_POST['item_type'] ) ? sanitize_key( wp_unslash( $_POST['item_type'] ) ) : 'blog';

			$seo_title   = isset( $_POST['seo_title'] ) ? sanitize_text_field( wp_unslash( $_POST['seo_title'] ) ) : '';
			$seo_desc    = isset( $_POST['seo_desc'] ) ? sanitize_textarea_field( wp_unslash( $_POST['seo_desc'] ) ) : '';
			$seo_keyword = isset( $_POST['seo_keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['seo_keyword'] ) ) : '';

			$post_arr = array(
				'post_title'   => $post_title,
				'post_content' => $post_content,
				'post_status'  => $post_status,
				'post_type'    => $post_type,
				'post_name'    => $post_slug,
			);

			$post_id = wp_insert_post( $post_arr );

			if ( ! is_wp_error( $post_id ) && $post_id ) {
				update_post_meta( $post_id, '_kinda_seo_title', $seo_title );
				update_post_meta( $post_id, '_kinda_seo_desc', $seo_desc );

				if ( ! empty( $seo_keyword ) ) {
					update_post_meta( $post_id, '_kinda_seo_keywords', $seo_keyword );
				}

				if ( $item_id > 0 ) {
					update_post_meta( $post_id, '_kinda_seo_source_id', $item_id );
					update_post_meta( $post_id, '_kinda_seo_source_type', $item_type );
					$backend_type = ( 'page' === $post_type || 'new_page' === $item_type ) ? 'new_page' : 'blog';
					$this->notify_backend_status( $backend_type, $item_id );
				}

				if ( ! empty( $post_slug ) ) {
					update_post_meta( $post_id, '_kinda_seo_source_slug', $post_slug );
				}

				// Redirect to WP post editor for editing
				$edit_link = get_edit_post_link( $post_id, 'raw' );
				if ( $edit_link ) {
					wp_safe_redirect( $edit_link );
				} else {
					wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic&success=post_created' ) );
				}
				exit;
			} else {
				wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic&error=creation_failed' ) );
				exit;
			}
		}

		if ( 'apply_meta' === $action ) {
			$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'kinda_seo_apply_meta_action' ) ) {
				wp_die( esc_html__( 'Security check failed. Please refresh the page and try again.', 'kinda-seo-manager' ) );
			}

			$row_id = isset( $_GET['id'] ) ? intval( $_GET['id'] ) : 0;
			if ( ! $row_id ) {
				wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic' ) );
				exit;
			}
			global $wpdb;
			$table_name = self::get_table_name();
			$row        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_name WHERE id = %d", $row_id ) );

			if ( ! $row ) {
				wp_safe_redirect( add_query_arg( 'error', 'row_not_found', admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic' ) ) );
				exit;
			}

			$page_data = json_decode( $row->page_data, true );
			if ( ! is_array( $page_data ) ) {
				$page_data = array();
			}

			$applied  = false;
			$path     = parse_url( $row->url, PHP_URL_PATH );
			$path     = trim( $path, '/' );
			$segments = explode( '/', $path );
			$slug     = end( $segments );

			// 1. Try finding if it's a taxonomy term first
			$term = null;
			if ( ! empty( $slug ) ) {
				$taxonomies = get_taxonomies( array( 'public' => true ), 'names' );
				foreach ( $taxonomies as $tax ) {
					$found_term = get_term_by( 'slug', $slug, $tax );
					if ( $found_term && ! is_wp_error( $found_term ) ) {
						$term = $found_term;
						break;
					}
				}
			}

			if ( $term ) {
				update_term_meta( $term->term_id, '_kinda_seo_title', $row->title );
				update_term_meta( $term->term_id, '_kinda_seo_seo_title', $row->title );

				update_term_meta( $term->term_id, '_kinda_seo_desc', $row->description );
				update_term_meta( $term->term_id, '_kinda_seo_seo_desc', $row->description );

				if ( strtolower( trim( $row->schema ) ) !== 'present' && ! empty( $row->schema ) ) {
					update_term_meta( $term->term_id, '_kinda_seo_schema', $row->schema );
					update_term_meta( $term->term_id, '_kinda_seo_seo_schema', $row->schema );
				}
				
				if ( ! empty( $page_data['faqs'] ) ) {
					update_term_meta( $term->term_id, '_kinda_seo_faqs', wp_json_encode( $page_data['faqs'] ) );
				}
				if ( ! empty( $page_data['meta_keywords'] ) ) {
					update_term_meta( $term->term_id, '_kinda_seo_keywords', $page_data['meta_keywords'] );
					update_term_meta( $term->term_id, '_kinda_seo_seo_keywords', $page_data['meta_keywords'] );
				}
				if ( ! empty( $page_data['canonical_url'] ) ) {
					update_term_meta( $term->term_id, '_kinda_seo_canonical', $page_data['canonical_url'] );
					update_term_meta( $term->term_id, '_kinda_seo_seo_canonical', $page_data['canonical_url'] );
				}
				if ( ! empty( $page_data['robots'] ) ) {
					update_term_meta( $term->term_id, '_kinda_seo_robots', $page_data['robots'] );
					update_term_meta( $term->term_id, '_kinda_seo_seo_robots', $page_data['robots'] );
				}
				
				if ( ! empty( $page_data['og_title'] ) ) {
					update_term_meta( $term->term_id, '_kinda_seo_og_title', $page_data['og_title'] );
				}
				if ( ! empty( $page_data['og_description'] ) ) {
					update_term_meta( $term->term_id, '_kinda_seo_og_desc', $page_data['og_description'] );
				}
				if ( ! empty( $page_data['og_image'] ) ) {
					update_term_meta( $term->term_id, '_kinda_seo_og_image', $page_data['og_image'] );
				}
				if ( ! empty( $page_data['og_type'] ) ) {
					update_term_meta( $term->term_id, '_kinda_seo_og_type', $page_data['og_type'] );
				}
				if ( ! empty( $page_data['twitter_title'] ) ) {
					update_term_meta( $term->term_id, '_kinda_seo_twitter_title', $page_data['twitter_title'] );
				}
				if ( ! empty( $page_data['twitter_description'] ) ) {
					update_term_meta( $term->term_id, '_kinda_seo_twitter_desc', $page_data['twitter_description'] );
				}
				if ( ! empty( $page_data['twitter_image'] ) ) {
					update_term_meta( $term->term_id, '_kinda_seo_twitter_image', $page_data['twitter_image'] );
				}
				if ( ! empty( $page_data['twitter_card'] ) ) {
					update_term_meta( $term->term_id, '_kinda_seo_twitter_card', $page_data['twitter_card'] );
				}

				$applied = true;
			} else {
				// 2. Try finding if it's a post/page/CPT
				$post_id = url_to_postid( $row->url );

				if ( ! $post_id && ! empty( $slug ) ) {
					$posts = get_posts( array(
						'name'        => $slug,
						'post_type'   => 'any',
						'post_status' => 'any',
						'numberposts' => 1,
					) );
					if ( ! empty( $posts ) ) {
						$post_id = $posts[0]->ID;
					}
				}

				if ( $post_id ) {
					update_post_meta( $post_id, '_kinda_seo_title', $row->title );
					update_post_meta( $post_id, '_kinda_seo_seo_title', $row->title );

					update_post_meta( $post_id, '_kinda_seo_desc', $row->description );
					update_post_meta( $post_id, '_kinda_seo_seo_desc', $row->description );

					if ( strtolower( trim( $row->schema ) ) !== 'present' && ! empty( $row->schema ) ) {
						update_post_meta( $post_id, '_kinda_seo_schema', $row->schema );
						update_post_meta( $post_id, '_kinda_seo_seo_schema', $row->schema );
					}
					
					if ( ! empty( $page_data['faqs'] ) ) {
						update_post_meta( $post_id, '_kinda_seo_faqs', wp_json_encode( $page_data['faqs'] ) );
					}
					if ( ! empty( $page_data['meta_keywords'] ) ) {
						update_post_meta( $post_id, '_kinda_seo_keywords', $page_data['meta_keywords'] );
						update_post_meta( $post_id, '_kinda_seo_seo_keywords', $page_data['meta_keywords'] );
					}
					if ( ! empty( $page_data['canonical_url'] ) ) {
						update_post_meta( $post_id, '_kinda_seo_canonical', $page_data['canonical_url'] );
						update_post_meta( $post_id, '_kinda_seo_seo_canonical', $page_data['canonical_url'] );
					}
					if ( ! empty( $page_data['robots'] ) ) {
						update_post_meta( $post_id, '_kinda_seo_robots', $page_data['robots'] );
						update_post_meta( $post_id, '_kinda_seo_seo_robots', $page_data['robots'] );
					}
					
					if ( ! empty( $page_data['og_title'] ) ) {
						update_post_meta( $post_id, '_kinda_seo_og_title', $page_data['og_title'] );
					}
					if ( ! empty( $page_data['og_description'] ) ) {
						update_post_meta( $post_id, '_kinda_seo_og_desc', $page_data['og_description'] );
					}
					if ( ! empty( $page_data['og_image'] ) ) {
						update_post_meta( $post_id, '_kinda_seo_og_image', $page_data['og_image'] );
					}
					if ( ! empty( $page_data['og_type'] ) ) {
						update_post_meta( $post_id, '_kinda_seo_og_type', $page_data['og_type'] );
					}
					if ( ! empty( $page_data['twitter_title'] ) ) {
						update_post_meta( $post_id, '_kinda_seo_twitter_title', $page_data['twitter_title'] );
					}
					if ( ! empty( $page_data['twitter_description'] ) ) {
						update_post_meta( $post_id, '_kinda_seo_twitter_desc', $page_data['twitter_description'] );
					}
					if ( ! empty( $page_data['twitter_image'] ) ) {
						update_post_meta( $post_id, '_kinda_seo_twitter_image', $page_data['twitter_image'] );
					}
					if ( ! empty( $page_data['twitter_card'] ) ) {
						update_post_meta( $post_id, '_kinda_seo_twitter_card', $page_data['twitter_card'] );
					}

					$applied = true;
				}
			}

			if ( $applied ) {
				$wpdb->update(
					$table_name,
					array( 'is_applied' => '1' ),
					array( 'id' => $row_id )
				);

				// Notify backend API about applied status
				$this->notify_backend_status( 'page', $row->tool_id, $row->url );

				wp_safe_redirect( add_query_arg( 'success', 'meta_applied', admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic' ) ) );
				exit;
			} else {
				wp_safe_redirect( add_query_arg( 'error', 'post_not_found', admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic' ) ) );
				exit;
			}
		}

		if ( 'rollback_meta' === $action ) {
			$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'kinda_seo_rollback_meta_action' ) ) {
				wp_die( esc_html__( 'Security check failed. Please refresh the page and try again.', 'kinda-seo-manager' ) );
			}

			$row_id = isset( $_GET['id'] ) ? intval( $_GET['id'] ) : 0;
			if ( ! $row_id ) {
				wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic' ) );
				exit;
			}
			global $wpdb;
			$table_name = self::get_table_name();
			$row        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_name WHERE id = %d", $row_id ) );

			if ( ! $row ) {
				wp_safe_redirect( add_query_arg( 'error', 'row_not_found', admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic' ) ) );
				exit;
			}

			$path     = parse_url( $row->url, PHP_URL_PATH );
			$path     = trim( $path, '/' );
			$segments = explode( '/', $path );
			$slug     = end( $segments );

			$term = null;
			if ( ! empty( $slug ) ) {
				$taxonomies = get_taxonomies( array( 'public' => true ), 'names' );
				foreach ( $taxonomies as $tax ) {
					$found_term = get_term_by( 'slug', $slug, $tax );
					if ( $found_term && ! is_wp_error( $found_term ) ) {
						$term = $found_term;
						break;
					}
				}
			}

			$fields_to_del = array(
				'title', 'seo_title',
				'desc', 'seo_desc',
				'schema', 'seo_schema',
				'keywords', 'seo_keywords',
				'canonical', 'seo_canonical', 'canonical_url',
				'robots', 'seo_robots',
				'og_title', 'og_desc', 'og_image', 'og_type',
				'twitter_title', 'twitter_desc', 'twitter_image', 'twitter_card',
				'seo_faqs'
			);

			if ( $term ) {
				foreach ( $fields_to_del as $f ) {
					delete_term_meta( $term->term_id, '_kinda_seo_' . $f );
				}
			} else {
				$post_id = url_to_postid( $row->url );
				if ( ! $post_id && ! empty( $slug ) ) {
					$posts = get_posts( array(
						'name'        => $slug,
						'post_type'   => 'any',
						'post_status' => 'any',
						'numberposts' => 1,
					) );
					if ( ! empty( $posts ) ) {
						$post_id = $posts[0]->ID;
					}
				}

				if ( $post_id ) {
					foreach ( $fields_to_del as $f ) {
						delete_post_meta( $post_id, '_kinda_seo_' . $f );
					}
				}
			}

			$wpdb->update(
				$table_name,
				array( 'is_applied' => '0' ),
				array( 'id' => $row_id )
			);

			wp_safe_redirect( add_query_arg( 'success', 'meta_removed', admin_url( 'admin.php?page=' . self::MENU_SLUG . '-magic' ) ) );
			exit;
		}
	}

	/**
	 * Checks if a WordPress post or page already exists for a suggested item.
	 * Returns WP_Post object if found, null otherwise.
	 */
	public static function get_existing_wp_post_for_item( $type, $item_id, $slug = '', $title = '' ) {
		global $wpdb;
		$post_type = ( 'new_page' === $type ) ? 'page' : 'post';

		// 1. Check by source ID post meta
		if ( $item_id > 0 ) {
			$post_id = $wpdb->get_var( $wpdb->prepare(
				"SELECT post_id FROM $wpdb->postmeta WHERE meta_key = '_kinda_seo_source_id' AND meta_value = %s LIMIT 1",
				strval( $item_id )
			) );
			if ( $post_id ) {
				$p = get_post( $post_id );
				if ( $p && 'trash' !== $p->post_status ) {
					return $p;
				}
			}
		}

		// 2. Check by slug (post_name)
		if ( ! empty( $slug ) ) {
			$clean_slug = sanitize_title( $slug );
			$post_id = $wpdb->get_var( $wpdb->prepare(
				"SELECT ID FROM $wpdb->posts WHERE post_name = %s AND post_type = %s AND post_status != 'trash' LIMIT 1",
				$clean_slug,
				$post_type
			) );
			if ( $post_id ) {
				$p = get_post( $post_id );
				if ( $p ) return $p;
			}
		}

		// 3. Check by exact title
		if ( ! empty( $title ) ) {
			$post_id = $wpdb->get_var( $wpdb->prepare(
				"SELECT ID FROM $wpdb->posts WHERE post_title = %s AND post_type = %s AND post_status != 'trash' LIMIT 1",
				$title,
				$post_type
			) );
			if ( $post_id ) {
				$p = get_post( $post_id );
				if ( $p ) return $p;
			}
		}

		return null;
	}

	/**
	 * AJAX Handler for updating image alt text.
	 */
	public function ajax_update_image_alt() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Permission denied.', 'kinda-seo-manager' ) ) );
		}

		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'kinda_seo_update_image_alt_action' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Security check failed.', 'kinda-seo-manager' ) ) );
		}

		$row_id    = isset( $_POST['row_id'] ) ? intval( $_POST['row_id'] ) : 0;
		$image_url = isset( $_POST['image_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['image_url'] ) ) ) : '';
		$alt_text  = isset( $_POST['alt_text'] ) ? sanitize_text_field( trim( wp_unslash( $_POST['alt_text'] ) ) ) : '';
		$page_url  = isset( $_POST['page_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['page_url'] ) ) ) : '';

		$result = $this->process_update_image_alt( $row_id, $page_url, $image_url, $alt_text );

		wp_send_json_success( array(
			'message' => esc_html__( 'Image alt text updated successfully!', 'kinda-seo-manager' ),
			'details' => $result,
		) );
	}

	/**
	 * Internal worker to update image alt text in Media Library, Post Content, and Database.
	 */
	public function process_update_image_alt( $row_id, $page_url, $image_url, $alt_text ) {
		$updated_attachment = false;
		$updated_post       = false;

		// 1. Try finding attachment ID in WordPress Media Library
		if ( ! empty( $image_url ) ) {
			$attachment_id = attachment_url_to_postid( $image_url );

			if ( ! $attachment_id ) {
				$filename = basename( parse_url( $image_url, PHP_URL_PATH ) );
				if ( ! empty( $filename ) ) {
					global $wpdb;
					$attachment_id = $wpdb->get_var( $wpdb->prepare(
						"SELECT post_id FROM $wpdb->postmeta WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s LIMIT 1",
						'%' . $wpdb->esc_like( $filename )
					) );
				}
			}

			if ( $attachment_id ) {
				update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt_text );
				$updated_attachment = true;
			}
		}

		// 2. Try finding page/post and updating post_content img alt tags
		$target_post_id = 0;
		if ( ! empty( $page_url ) ) {
			$target_post_id = url_to_postid( $page_url );
			if ( ! $target_post_id ) {
				$path     = trim( parse_url( $page_url, PHP_URL_PATH ), '/' );
				$segments = explode( '/', $path );
				$slug     = end( $segments );
				if ( ! empty( $slug ) ) {
					$posts = get_posts( array(
						'name'        => $slug,
						'post_type'   => 'any',
						'post_status' => 'any',
						'numberposts' => 1,
					) );
					if ( ! empty( $posts ) ) {
						$target_post_id = $posts[0]->ID;
					}
				}
			}
		}

		if ( $target_post_id ) {
			$post = get_post( $target_post_id );
			if ( $post && ! empty( $post->post_content ) ) {
				$content  = $post->post_content;
				$modified = false;

				if ( ! empty( $image_url ) ) {
					$filename = basename( parse_url( $image_url, PHP_URL_PATH ) );
					$pattern  = '/<img\b([^>]*\bsrc=[\'"][^\'"]*' . preg_quote( $filename, '/' ) . '[^\'"]*[\'"][^>]*)>/i';
					if ( preg_match( $pattern, $content ) ) {
						$content = preg_replace_callback( $pattern, function( $matches ) use ( $alt_text ) {
							$img_tag = $matches[0];
							if ( preg_match( '/\balt=([\'"])(.*?)\1/i', $img_tag ) ) {
								return preg_replace( '/\balt=([\'"])(.*?)\1/i', 'alt="' . esc_attr( $alt_text ) . '"', $img_tag );
							} else {
								return str_replace( '<img ', '<img alt="' . esc_attr( $alt_text ) . '" ', $img_tag );
							}
						}, $content );
						$modified = true;
					}
				}

				if ( $modified ) {
					wp_update_post( array(
						'ID'           => $target_post_id,
						'post_content' => $content,
					) );
					$updated_post = true;
				}

				update_post_meta( $target_post_id, '_kinda_seo_image_alt_tags', $alt_text );
			}
		}

		// 3. Update DB applicable_data record to remember updated alt text
		if ( $row_id ) {
			global $wpdb;
			$table_name = self::get_table_name();
			$row        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_name WHERE id = %d", $row_id ) );
			if ( $row ) {
				$pd = json_decode( $row->page_data, true );
				if ( ! is_array( $pd ) ) {
					$pd = array();
				}
				$pd['image_alt_tags']    = $alt_text;
				$pd['image_alt_updated'] = current_time( 'mysql' );

				$wpdb->update(
					$table_name,
					array( 'page_data' => wp_json_encode( $pd ) ),
					array( 'id' => $row_id )
				);
			}
		}

		return array(
			'updated_attachment' => $updated_attachment,
			'updated_post'       => $updated_post,
		);
	}

	/**
	 * Adds custom SEO columns to post and page list tables.
	 */
	public function add_custom_seo_columns( $columns ) {
		$new_columns = array();
		foreach ( $columns as $key => $title ) {
			$new_columns[ $key ] = $title;
			if ( 'title' === $key ) {
				$new_columns['kinda_seo_title']  = __( 'Kinda SEO Title', 'kinda-seo-manager' );
				$new_columns['kinda_seo_desc']   = __( 'Kinda SEO Description', 'kinda-seo-manager' );
				$new_columns['kinda_seo_status'] = __( 'Kinda SEO Status', 'kinda-seo-manager' );
			}
		}
		return $new_columns;
	}

	/**
	 * Renders custom column values for posts and pages list tables.
	 */
	public function render_custom_seo_columns( $column_name, $post_id ) {
		$title = get_post_meta( $post_id, '_kinda_seo_title', true );
		if ( empty( $title ) ) {
			$title = get_post_meta( $post_id, '_kinda_seo_seo_title', true );
		}

		$desc = get_post_meta( $post_id, '_kinda_seo_desc', true );
		if ( empty( $desc ) ) {
			$desc = get_post_meta( $post_id, '_kinda_seo_seo_desc', true );
		}

		if ( 'kinda_seo_title' === $column_name ) {
			if ( ! empty( $title ) ) {
				echo '<strong style="color: #2c3338;">' . esc_html( $title ) . '</strong>';
			} else {
				echo '<span style="color:#94a3b8; font-style:italic;">' . esc_html__( 'No title override', 'kinda-seo-manager' ) . '</span>';
			}
		}

		if ( 'kinda_seo_desc' === $column_name ) {
			if ( ! empty( $desc ) ) {
				echo esc_html( $desc );
			} else {
				echo '<span style="color:#94a3b8; font-style:italic;">' . esc_html__( 'No description override', 'kinda-seo-manager' ) . '</span>';
			}
		}

		if ( 'kinda_seo_status' === $column_name ) {
			if ( ! empty( $title ) || ! empty( $desc ) ) {
				echo '<span style="background:#eef3ff; color:#2f55d4; font-size:10px; font-weight:600; padding:2px 8px; border-radius:4px; display:inline-block; border:1px solid #c9d6fb;">Applied</span>';
			} else {
				echo '<span style="background:#f1f5f9; color:#64748b; font-size:10px; font-weight:600; padding:2px 8px; border-radius:4px; display:inline-block; border:1px solid #e2e8f0;">Not Applied</span>';
			}
		}
	}

	/**
	 * Removes Yoast SEO classic metabox.
	 */
	public function remove_yoast_metabox() {
		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return;
		}

		$has_title = get_post_meta( $post_id, '_kinda_seo_title', true );
		if ( empty( $has_title ) ) {
			$has_title = get_post_meta( $post_id, '_kinda_seo_seo_title', true );
		}

		$has_desc = get_post_meta( $post_id, '_kinda_seo_desc', true );
		if ( empty( $has_desc ) ) {
			$has_desc = get_post_meta( $post_id, '_kinda_seo_seo_desc', true );
		}

		if ( ! empty( $has_title ) || ! empty( $has_desc ) ) {
			$post_types = get_post_types( array( 'public' => true ), 'names' );
			foreach ( $post_types as $post_type ) {
				remove_meta_box( 'wpseo_meta', $post_type, 'normal' );
			}
		}
	}

	/**
	 * Validates whether an API endpoint URL belongs to an approved whitelist.
	 * Prevents SSRF (Server-Side Request Forgery) attacks.
	 *
	 * @param string $url Endpoint URL to check.
	 * @return bool True if allowed, false otherwise.
	 */
	public static function is_allowed_api_url( $url ) {
		if ( empty( $url ) || ! is_string( $url ) ) {
			return false;
		}

		$parsed = wp_parse_url( $url );
		if ( ! $parsed || empty( $parsed['host'] ) ) {
			return false;
		}

		$host   = strtolower( $parsed['host'] );
		$scheme = isset( $parsed['scheme'] ) ? strtolower( $parsed['scheme'] ) : '';

		// Allow local development endpoints only if WP_DEBUG or KINDA_SEO_DEV_MODE is enabled
		$is_dev = ( defined( 'WP_DEBUG' ) && WP_DEBUG ) || ( defined( 'KINDA_SEO_DEV_MODE' ) && KINDA_SEO_DEV_MODE );
		if ( $is_dev && in_array( $host, array( 'localhost', '127.0.0.1' ), true ) ) {
			return true;
		}

		// Must use HTTPS in production
		if ( 'https' !== $scheme ) {
			return false;
		}

		// Production Whitelist
		$allowed_hosts = array(
			'api.seokinda.com',
			'seokinda.com',
			'www.seokinda.com',
			'app.seokinda.com',
			'staging.seokinda.com',
		);

		return in_array( $host, $allowed_hosts, true );
	}

	/**
	 * Validates that an API token adheres to strict alphanumeric format.
	 * Prevents injection attacks and malformed header/query requests.
	 *
	 * @param string $token API Token.
	 * @return bool True if valid, false otherwise.
	 */
	public static function is_valid_api_token( $token ) {
		if ( empty( $token ) || ! is_string( $token ) ) {
			return false;
		}
		// Tokens must be 16-128 alphanumeric characters (including underscores and hyphens)
		return (bool) preg_match( '/^[a-zA-Z0-9_\-]{16,128}$/', trim( $token ) );
	}

	/**
	 * Robust and secure HTTP GET request using WordPress HTTP API.
	 *
	 * @param string $url Target API endpoint URL.
	 * @param string $token Optional API token.
	 * @return array Array with success boolean, body string, or error string.
	 */
	public function fetch_api_data( $url, $token = '' ) {
		if ( ! self::is_allowed_api_url( $url ) ) {
			return array( 'success' => false, 'error' => 'API request blocked: destination URL is not in the allowed domain whitelist.' );
		}

		if ( ! empty( $token ) && ! self::is_valid_api_token( $token ) ) {
			return array( 'success' => false, 'error' => 'API request blocked: invalid token format.' );
		}

		$headers = array(
			'Accept'           => 'application/json, text/plain, */*',
			'User-Agent'       => 'WordPress/Kinda-SEO-Manager-' . ( defined( 'KINDA_SEO_MANAGER_VERSION' ) ? KINDA_SEO_MANAGER_VERSION : '1.0.0' ) . '; ' . home_url(),
			'X-WordPress-Site' => home_url(),
			'X-Plugin-Version' => defined( 'KINDA_SEO_MANAGER_VERSION' ) ? KINDA_SEO_MANAGER_VERSION : '1.0.0',
		);

		if ( ! empty( $token ) ) {
			$headers['X-Plugin-Token'] = $token;
		}

		$response = wp_remote_get( $url, array(
			'timeout'     => 45,
			'redirection' => 5,
			'httpversion' => '1.1',
			'headers'     => $headers,
		) );

		if ( ! is_wp_error( $response ) ) {
			$code = wp_remote_retrieve_response_code( $response );
			$body = wp_remote_retrieve_body( $response );
			if ( $code >= 200 && $code < 300 && ! empty( $body ) ) {
				return array( 'success' => true, 'body' => $body, 'code' => $code );
			}
		}

		$error_message = is_wp_error( $response ) ? $response->get_error_message() : 'Empty response received from server.';
		return array( 'success' => false, 'error' => $error_message );
	}
}
