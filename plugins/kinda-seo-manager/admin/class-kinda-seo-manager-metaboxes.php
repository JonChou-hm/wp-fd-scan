<?php
/**
 * Handles metaboxes on post types and fields on taxonomy screens.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Kinda_SEO_Manager_Metaboxes {

	/**
	 * Register actions and filters.
	 */
	public function run() {
		// Metaboxes for post editing screens.
		add_action( 'add_meta_boxes', array( $this, 'add_seo_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_seo_meta_box' ) );

		// Hook into all public taxonomies.
		add_action( 'init', array( $this, 'register_taxonomy_hooks' ), 20 );

		// Load custom styles and scripts.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_metabox_assets' ) );
	}

	/**
	 * Enqueue assets only on post/page edit and taxonomy term edit pages.
	 */
	public function enqueue_metabox_assets( $hook ) {
		$current_screen = get_current_screen();

		$is_post_edit = in_array( $hook, array( 'post.php', 'post-new.php' ), true );
		$is_term_edit = ( $current_screen && 'term' === $current_screen->base );

		if ( ! $is_post_edit && ! $is_term_edit ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( 'kinda-seo-admin-meta-css', KINDA_SEO_MANAGER_PLUGIN_URL . 'assets/css/admin-kinda-seo.css', array(), KINDA_SEO_MANAGER_VERSION );
		wp_enqueue_script( 'kinda-seo-admin-meta-js', KINDA_SEO_MANAGER_PLUGIN_URL . 'assets/js/admin-kinda-seo.js', array( 'jquery' ), KINDA_SEO_MANAGER_VERSION, true );

		// Pass data to JS for live snippet preview.
		wp_localize_script( 'kinda-seo-admin-meta-js', 'kindaSeoData', array(
			'siteName'    => get_bloginfo( 'name' ),
			'separator'   => $this->get_title_separator(),
			'defaultDesc' => get_bloginfo( 'description' ),
		) );
	}

	/**
	 * Register hooks for all public taxonomies.
	 */
	public function register_taxonomy_hooks() {
		$taxonomies = get_taxonomies( array( 'public' => true ), 'names' );

		foreach ( $taxonomies as $taxonomy ) {
			add_action( "{$taxonomy}_edit_form_fields", array( $this, 'edit_taxonomy_fields' ) );
			add_action( "create_{$taxonomy}", array( $this, 'save_taxonomy_fields' ) );
			add_action( "edited_{$taxonomy}", array( $this, 'save_taxonomy_fields' ) );
		}
	}

	/**
	 * Registers the metabox for all public post types.
	 */
	public function add_seo_meta_box() {
		$post_types = get_post_types( array( 'public' => true ), 'names' );

		foreach ( $post_types as $post_type ) {
			if ( 'attachment' === $post_type ) {
				continue;
			}
			add_meta_box(
				'kinda_seo_metadata',
				__( 'Kinda SEO - SEO Settings', 'kinda-seo-manager' ),
				array( $this, 'render_seo_meta_box' ),
				$post_type,
				'normal',
				'high'
			);
		}
	}

	/**
	 * Helper to get meta field.
	 */
	private function get_meta_field( $object_id, $key, $type = 'post' ) {
		$fallback_map = array(
			'seo_title'    => 'title',
			'seo_desc'     => 'desc',
			'seo_keywords' => 'keywords',
			'seo_schema'   => 'schema',
			'title'        => 'seo_title',
			'desc'         => 'seo_desc',
			'keywords'     => 'seo_keywords',
			'schema'       => 'seo_schema',
		);

		if ( 'post' === $type ) {
			$val = get_post_meta( $object_id, '_kinda_seo_' . $key, true );
			if ( ( '' === $val || null === $val ) && isset( $fallback_map[ $key ] ) ) {
				$val = get_post_meta( $object_id, '_kinda_seo_' . $fallback_map[ $key ], true );
			}
			return $val;
		} else {
			$val = get_term_meta( $object_id, '_kinda_seo_' . $key, true );
			if ( ( '' === $val || null === $val ) && isset( $fallback_map[ $key ] ) ) {
				$val = get_term_meta( $object_id, '_kinda_seo_' . $fallback_map[ $key ], true );
			}
			return $val;
		}
	}

	/**
	 * Renders the metabox contents using a partial template.
	 */
	public function render_seo_meta_box( $post ) {
		$post_id         = $post->ID;
		$seo_title       = $this->get_meta_field( $post_id, 'seo_title', 'post' );
		$seo_desc        = $this->get_meta_field( $post_id, 'seo_desc', 'post' );
		$seo_keywords    = $this->get_meta_field( $post_id, 'seo_keywords', 'post' );
		$seo_schema      = $this->get_meta_field( $post_id, 'seo_schema', 'post' );
		$robots_noindex  = $this->get_meta_field( $post_id, 'robots_noindex', 'post' );
		$robots_nofollow = $this->get_meta_field( $post_id, 'robots_nofollow', 'post' );
		$og_title        = $this->get_meta_field( $post_id, 'og_title', 'post' );
		$og_desc         = $this->get_meta_field( $post_id, 'og_desc', 'post' );
		$og_image        = $this->get_meta_field( $post_id, 'og_image', 'post' );
		$twitter_title   = $this->get_meta_field( $post_id, 'twitter_title', 'post' );
		$twitter_desc    = $this->get_meta_field( $post_id, 'twitter_desc', 'post' );
		$twitter_image   = $this->get_meta_field( $post_id, 'twitter_image', 'post' );

		include KINDA_SEO_MANAGER_PLUGIN_DIR . 'admin/partials/metabox-layout.php';
	}

	/**
	 * Taxonomy callback to render taxonomy fields on "Edit Term" screen.
	 */
	public function edit_taxonomy_fields( $term ) {
		$term_id         = $term->term_id;
		$seo_title       = $this->get_meta_field( $term_id, 'seo_title', 'term' );
		$seo_desc        = $this->get_meta_field( $term_id, 'seo_desc', 'term' );
		$seo_keywords    = $this->get_meta_field( $term_id, 'seo_keywords', 'term' );
		$seo_schema      = $this->get_meta_field( $term_id, 'seo_schema', 'term' );
		$robots_noindex  = $this->get_meta_field( $term_id, 'robots_noindex', 'term' );
		$robots_nofollow = $this->get_meta_field( $term_id, 'robots_nofollow', 'term' );
		$og_title        = $this->get_meta_field( $term_id, 'og_title', 'term' );
		$og_desc         = $this->get_meta_field( $term_id, 'og_desc', 'term' );
		$og_image        = $this->get_meta_field( $term_id, 'og_image', 'term' );
		$twitter_title   = $this->get_meta_field( $term_id, 'twitter_title', 'term' );
		$twitter_desc    = $this->get_meta_field( $term_id, 'twitter_desc', 'term' );
		$twitter_image   = $this->get_meta_field( $term_id, 'twitter_image', 'term' );

		include KINDA_SEO_MANAGER_PLUGIN_DIR . 'admin/partials/taxonomy-fields.php';
	}

	/**
	 * Saves SEO metadata for singular posts.
	 */
	public function save_seo_meta_box( $post_id ) {
		$nonce = isset( $_POST['kinda_seo_nonce'] ) ? sanitize_key( wp_unslash( $_POST['kinda_seo_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'kinda_seo_save_seo_data' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		$post_type = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';
		if ( 'page' === $post_type ) {
			if ( ! current_user_can( 'edit_page', $post_id ) ) {
				return;
			}
		} else {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				return;
			}
		}

		$this->save_meta_values( $post_id, 'post' );
	}

	/**
	 * Saves SEO metadata for taxonomy terms.
	 */
	public function save_taxonomy_fields( $term_id ) {
		$nonce = isset( $_POST['kinda_seo_nonce'] ) ? sanitize_key( wp_unslash( $_POST['kinda_seo_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'kinda_seo_save_seo_data' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}

		$this->save_meta_values( $term_id, 'term' );
	}

	/**
	 * Helper function to update meta.
	 */
	private function save_meta_values( $object_id, $type = 'post' ) {
		$fields = array(
			'seo_title'       => 'sanitize_text_field',
			'seo_desc'        => 'sanitize_textarea_field',
			'seo_keywords'    => 'sanitize_text_field',
			'seo_schema'      => array( $this, 'sanitize_schema_code' ),
			'robots_noindex'  => 'intval',
			'robots_nofollow' => 'intval',
			'og_title'        => 'sanitize_text_field',
			'og_desc'         => 'sanitize_textarea_field',
			'og_image'        => 'esc_url_raw',
			'twitter_title'   => 'sanitize_text_field',
			'twitter_desc'    => 'sanitize_textarea_field',
			'twitter_image'   => 'esc_url_raw',
		);

		$fallback_map = array(
			'seo_title'    => 'title',
			'seo_desc'     => 'desc',
			'seo_keywords' => 'keywords',
			'seo_schema'   => 'schema',
		);

		foreach ( $fields as $field_key => $sanitize_fn ) {
			$post_key = 'kinda_seo_' . $field_key;
			if ( isset( $_POST[ $post_key ] ) ) {
				$value = call_user_func( $sanitize_fn, wp_unslash( $_POST[ $post_key ] ) );
				if ( 'post' === $type ) {
					update_post_meta( $object_id, '_kinda_seo_' . $field_key, $value );
					if ( isset( $fallback_map[ $field_key ] ) ) {
						update_post_meta( $object_id, '_kinda_seo_' . $fallback_map[ $field_key ], $value );
					}
				} else {
					update_term_meta( $object_id, '_kinda_seo_' . $field_key, $value );
					if ( isset( $fallback_map[ $field_key ] ) ) {
						update_term_meta( $object_id, '_kinda_seo_' . $fallback_map[ $field_key ], $value );
					}
				}
			} else {
				if ( in_array( $field_key, array( 'robots_noindex', 'robots_nofollow' ), true ) ) {
					if ( 'post' === $type ) {
						update_post_meta( $object_id, '_kinda_seo_' . $field_key, 0 );
					} else {
						update_term_meta( $object_id, '_kinda_seo_' . $field_key, 0 );
					}
				}
			}
		}
	}

	/**
	 * Sanitizes raw schema JSON, stripping outer script tags and HTML tags.
	 */
	public function sanitize_schema_code( $schema ) {
		$schema = preg_replace( '#<script[^>]*>(.*?)</script>#is', '$1', $schema );
		$schema = wp_strip_all_tags( $schema );
		return trim( $schema );
	}

	/**
	 * Fetches the global settings separator fallback.
	 */
	private function get_title_separator() {
		$general_options = get_option( 'kinda_seo_general_settings', array() );
		return isset( $general_options['title_separator'] ) ? $general_options['title_separator'] : '-';
	}
}
