<?php
/**
 * Bulk editor for SEO titles and descriptions, and the same fields in Quick Edit.
 *
 * Edits only touch AriSEO's own post meta, so saving here never changes a post's
 * "last modified" date.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bulk and Quick Edit.
 */
class AriSEO_Bulk {

	const PER_PAGE = 20;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'ariseo_settings_tabs', array( __CLASS__, 'tab' ), 20 );
		add_action( 'ariseo_settings_tab_bulk', array( __CLASS__, 'render' ) );
		add_action( 'wp_ajax_ariseo_bulk_save', array( __CLASS__, 'ajax_save' ) );
		add_action( 'quick_edit_custom_box', array( __CLASS__, 'quick_edit_box' ), 10, 2 );
		add_action( 'save_post', array( __CLASS__, 'quick_edit_save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_menu', array( __CLASS__, 'editor_menu' ) );
	}

	/**
	 * Add the tab before "Redirects" (or "Import & tools").
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function tab( $tabs ) {
		$out = array();
		foreach ( $tabs as $slug => $label ) {
			if ( ! isset( $out['bulk'] ) && in_array( $slug, array( 'redirects', 'tools' ), true ) ) {
				$out['bulk'] = __( 'Bulk editor', 'ariseo' );
			}
			$out[ $slug ] = $label;
		}
		if ( ! isset( $out['bulk'] ) ) {
			$out['bulk'] = __( 'Bulk editor', 'ariseo' );
		}
		return $out;
	}

	/**
	 * Scripts for the bulk editor and Quick Edit.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function assets( $hook ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen detection only.
		$bulk = ( isset( $_GET['page'], $_GET['tab'] ) && AriSEO_Admin::SLUG === $_GET['page'] && 'bulk' === $_GET['tab'] ) || ( isset( $_GET['page'] ) && self::EDITOR_PAGE === $_GET['page'] );
		if ( 'edit.php' !== $hook && ! $bulk ) {
			return;
		}
		wp_enqueue_script( 'ariseo-bulk', ARISEO_URL . 'assets/js/bulk.js', array( 'wp-i18n' ), ARISEO_VERSION, true );
		wp_set_script_translations( 'ariseo-bulk', 'ariseo', ARISEO_DIR . 'languages' );
		wp_localize_script(
			'ariseo-bulk',
			'ariseoBulk',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'ariseo_bulk' ),
			)
		);
	}

	/**
	 * Post types the editor covers.
	 *
	 * @return array name => label
	 */
	public static function post_types() {
		$out = array();
		foreach ( AriSEO_Options::post_types() as $name => $obj ) {
			if ( 'attachment' !== $name && AriSEO_Editor::enabled_for( $name ) ) {
				$out[ $name ] = $obj->labels->name;
			}
		}
		return $out;
	}

	/**
	 * Title the page gets when no SEO title is written.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function default_title( WP_Post $post ) {
		$front    = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID;
		$template = $front ? AriSEO_Options::get( 'home_title' ) : AriSEO_Options::get( 'pt_' . $post->post_type . '_title' );
		return AriSEO_Vars::replace(
			(string) $template,
			array(
				'post' => $post,
				'kind' => 'singular',
			)
		);
	}

	/**
	 * Description the page gets when none is written.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function default_desc( WP_Post $post ) {
		$front    = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post->ID;
		$template = $front && '' !== trim( (string) AriSEO_Options::get( 'home_desc' ) ) ? AriSEO_Options::get( 'home_desc' ) : AriSEO_Options::get( 'pt_' . $post->post_type . '_desc' );
		return AriSEO_Vars::replace(
			(string) $template,
			array(
				'post' => $post,
				'kind' => 'singular',
			)
		);
	}

	/**
	 * Values written more than once, for the duplicate filters.
	 *
	 * Titles compare the written SEO title, or the post title when none is written,
	 * because the same template then gives the same result.
	 *
	 * @param string $field     title|desc.
	 * @param string $post_type Post type.
	 * @return string[]|null Null when the lookup failed.
	 */
	public static function duplicate_values( $field, $post_type ) {
		global $wpdb;
		$key = 'title' === $field ? '_ariseo_title' : '_ariseo_desc';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one grouped lookup for an admin filter.
		if ( 'title' === $field ) {
			$values = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT v FROM ( SELECT COALESCE( NULLIF( m.meta_value, '' ), p.post_title ) AS v FROM {$wpdb->posts} p
					LEFT JOIN {$wpdb->postmeta} m ON ( m.post_id = p.ID AND m.meta_key = %s )
					WHERE p.post_type = %s AND p.post_status = 'publish' ) t
					WHERE v <> '' GROUP BY v HAVING COUNT(*) > 1 LIMIT 500",
					$key,
					$post_type
				)
			);
		} else {
			$values = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
					WHERE m.meta_key = %s AND m.meta_value <> '' AND p.post_type = %s AND p.post_status = 'publish'
					GROUP BY m.meta_value HAVING COUNT(*) > 1 LIMIT 500",
					$key,
					$post_type
				)
			);
		}
		// phpcs:enable
		return '' !== $wpdb->last_error ? null : array_map( 'strval', (array) $values );
	}

	/**
	 * Posts for one page of the editor.
	 *
	 * @param string $post_type Post type.
	 * @param string $show      all|no_title|no_desc|dup_title|dup_desc.
	 * @param int    $paged     Page.
	 * @param string $search    Search text.
	 * @return array posts, total, error.
	 */
	public static function query( $post_type, $show, $paged = 1, $search = '' ) {
		$args = array(
			'post_type'              => $post_type,
			'post_status'            => 'publish',
			'posts_per_page'         => self::PER_PAGE,
			'paged'                  => max( 1, (int) $paged ),
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'update_post_term_cache' => false,
			'lang'                   => '', // All languages (Polylang).
			'suppress_filters'       => false,
		);
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		$missing = function ( $key ) {
			return array(
				'relation' => 'OR',
				array(
					'key'     => $key,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => $key,
					'value' => '',
				),
			);
		};
		if ( 'no_title' === $show ) {
			$args['meta_query'] = $missing( '_ariseo_title' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin filter.
		} elseif ( 'no_desc' === $show ) {
			$args['meta_query'] = $missing( '_ariseo_desc' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin filter.
		} elseif ( 'dup_title' === $show || 'dup_desc' === $show ) {
			$field  = 'dup_title' === $show ? 'title' : 'desc';
			$values = self::duplicate_values( $field, $post_type );
			if ( null === $values ) {
				return array(
					'posts' => array(),
					'total' => 0,
					'error' => true,
				);
			}
			if ( ! $values ) {
				return array(
					'posts' => array(),
					'total' => 0,
					'error' => false,
				);
			}
			$ids = self::ids_with_values( $field, $post_type, $values );
			if ( null === $ids ) {
				return array(
					'posts' => array(),
					'total' => 0,
					'error' => true,
				);
			}
			$args['post__in'] = $ids ? $ids : array( 0 );
			// Duplicates next to each other.
			$args['orderby'] = 'title';
		}
		$q = new WP_Query( $args );
		return array(
			'posts' => $q->posts,
			'total' => (int) $q->found_posts,
			'error' => false,
		);
	}

	/**
	 * Published post IDs whose (effective) value is in a list.
	 *
	 * @param string   $field     title|desc.
	 * @param string   $post_type Post type.
	 * @param string[] $values    Values.
	 * @return int[]|null
	 */
	private static function ids_with_values( $field, $post_type, $values ) {
		global $wpdb;
		$in  = implode( ',', array_fill( 0, count( $values ), '%s' ) );
		$key = 'title' === $field ? '_ariseo_title' : '_ariseo_desc';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %s per value is built above; $args holds the key, the post type and every value.
		$args = array_merge( array( $key, $post_type ), $values );
		if ( 'title' === $field ) {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON ( m.post_id = p.ID AND m.meta_key = %s )
					WHERE p.post_type = %s AND p.post_status = 'publish' AND COALESCE( NULLIF( m.meta_value, '' ), p.post_title ) IN ($in)",
					$args
				)
			);
		} else {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON ( m.post_id = p.ID AND m.meta_key = %s )
					WHERE p.post_type = %s AND p.post_status = 'publish' AND m.meta_value IN ($in)",
					$args
				)
			);
		}
		// phpcs:enable
		return '' !== $wpdb->last_error ? null : array_map( 'intval', (array) $ids );
	}

	/**
	 * Who may use the bulk editor: the roles chosen under Settings → Who can use AriSEO
	 * (editors by default). Each save is still checked against the post itself.
	 */
	const CAP = 'ariseo_bulk';

	/**
	 * Page slug of the bulk editor for editors, who cannot open the AriSEO settings.
	 */
	const EDITOR_PAGE = 'ariseo-bulk';

	/**
	 * Query arguments of the screen the bulk editor is shown on.
	 *
	 * @return array
	 */
	public static function location() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen detection only.
		if ( isset( $_GET['page'] ) && self::EDITOR_PAGE === $_GET['page'] ) {
			return array( 'page' => self::EDITOR_PAGE );
		}
		return array(
			'page' => AriSEO_Admin::SLUG,
			'tab'  => 'bulk',
		);
	}

	/**
	 * The same, as hidden form fields.
	 *
	 * @return string
	 */
	private static function hidden_location() {
		$out = '';
		foreach ( self::location() as $name => $value ) {
			$out .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
		}
		return $out;
	}

	/**
	 * Editors' own menu item. Administrators reach the bulk editor under Content tools.
	 */
	public static function editor_menu() {
		if ( current_user_can( 'manage_options' ) || ! current_user_can( self::CAP ) ) {
			return;
		}
		add_menu_page( __( 'SEO bulk editor', 'ariseo' ), __( 'SEO bulk editor', 'ariseo' ), self::CAP, self::EDITOR_PAGE, array( __CLASS__, 'editor_page' ), 'dashicons-search', 81 );
	}

	/**
	 * Editors' bulk editor screen.
	 */
	public static function editor_page() {
		echo '<div class="wrap ariseo-wrap"><h1>' . esc_html__( 'SEO bulk editor', 'ariseo' ) . '</h1><hr class="wp-header-end">';
		self::render();
		echo '</div>';
	}

	/**
	 * The bulk editor tab.
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$types = self::post_types();
		if ( ! $types ) {
			echo '<section class="ariseo-card"><p>' . esc_html__( 'The AriSEO box is switched off for every post type.', 'ariseo' ) . '</p></section>';
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters only.
		$type   = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		$type   = isset( $types[ $type ] ) ? $type : (string) key( $types );
		$show   = isset( $_GET['show'] ) ? sanitize_key( wp_unslash( $_GET['show'] ) ) : 'all';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		$filters = array(
			'all'       => __( 'All', 'ariseo' ),
			'no_title'  => __( 'No SEO title written', 'ariseo' ),
			'no_desc'   => __( 'No description written', 'ariseo' ),
			'dup_title' => __( 'Same title as another page', 'ariseo' ),
			'dup_desc'  => __( 'Same description as another page', 'ariseo' ),
		);
		$show = isset( $filters[ $show ] ) ? $show : 'all';

		echo '<section class="ariseo-card"><h2>' . esc_html__( 'Bulk editor', 'ariseo' ) . '</h2>';
		echo '<p class="ariseo-intro">' . esc_html__( 'Write SEO titles and descriptions for many pages at once. Leave a field empty to use the template shown in grey. Saving here does not change the posts themselves or their “last modified” date.', 'ariseo' ) . '</p>';

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hidden_location() escapes every name and value with esc_attr().
		echo '<form method="get" class="ariseo-bulk-filters">' . self::hidden_location();
		echo '<label for="ariseo-bulk-type">' . esc_html__( 'Content', 'ariseo' ) . '</label> <select id="ariseo-bulk-type" name="type">';
		foreach ( $types as $name => $label ) {
			echo '<option value="' . esc_attr( $name ) . '"' . selected( $type, $name, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <label for="ariseo-bulk-show">' . esc_html__( 'Show', 'ariseo' ) . '</label> <select id="ariseo-bulk-show" name="show">';
		foreach ( $filters as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $show, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <label class="screen-reader-text" for="ariseo-bulk-s">' . esc_html__( 'Search', 'ariseo' ) . '</label><input type="search" id="ariseo-bulk-s" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search titles', 'ariseo' ) . '" /> ';
		submit_button( __( 'Filter', 'ariseo' ), 'secondary', '', false );
		echo '</form>';

		$data = self::query( $type, $show, $paged, $search );
		if ( $data['error'] ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The list could not be loaded. Please reload the page.', 'ariseo' ) . '</p></div></section>';
			return;
		}
		if ( ! $data['posts'] ) {
			echo '<p class="ariseo-bulk-empty">' . esc_html( 'all' === $show && '' === $search ? __( 'Nothing published yet.', 'ariseo' ) : __( 'Nothing to fix here.', 'ariseo' ) ) . '</p></section>';
			return;
		}

		echo '<p class="ariseo-bulk-status" role="status" aria-live="polite"></p>';
		echo '<div class="ariseo-bulk-list">';
		foreach ( $data['posts'] as $post ) {
			self::row( $post );
		}
		echo '</div>';
		echo '<p class="ariseo-bulk-saveall"><button type="button" class="button button-primary ariseo-bulk-save-all" disabled>' . esc_html__( 'Save all changes', 'ariseo' ) . '</button></p>';

		$pages = (int) ceil( $data['total'] / self::PER_PAGE );
		if ( $pages > 1 ) {
			$base = add_query_arg(
				self::location() + array(
					'type'  => $type,
					'show'  => $show,
					's'     => '' !== $search ? $search : null,
					'paged' => '%#%',
				),
				admin_url( 'admin.php' )
			);
			echo '<nav class="ariseo-pages" aria-label="' . esc_attr__( 'Pages', 'ariseo' ) . '">' . wp_kses_post(
				paginate_links(
					array(
						'base'    => $base,
						'format'  => '',
						'current' => $paged,
						'total'   => $pages,
					)
				)
			) . '</nav>';
		}
		echo '</section>';
	}

	/**
	 * One post row.
	 *
	 * @param WP_Post $post Post.
	 */
	private static function row( WP_Post $post ) {
		$id    = (int) $post->ID;
		$title = AriSEO_Meta::post( $id, 'title' );
		$desc  = AriSEO_Meta::post( $id, 'desc' );
		$name  = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'ariseo' );
		echo '<div class="ariseo-bulk-row" data-id="' . esc_attr( (string) $id ) . '">';
		echo '<div class="ariseo-bulk-post"><strong>' . esc_html( $name ) . '</strong> ';
		echo '<a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html__( 'Edit', 'ariseo' ) . '<span class="screen-reader-text"> ' . esc_html( $name ) . '</span></a> · ';
		echo '<a href="' . esc_url( (string) get_permalink( $id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View', 'ariseo' ) . '<span class="screen-reader-text"> ' . esc_html( $name ) . '</span></a></div>';
		echo '<div class="ariseo-bulk-fields">';
		echo '<div class="ariseo-bulk-field"><label for="ariseo-bt-' . esc_attr( (string) $id ) . '">' . esc_html__( 'SEO title', 'ariseo' ) . '</label>';
		echo '<input type="text" id="ariseo-bt-' . esc_attr( (string) $id ) . '" class="large-text" data-field="title" data-max="60" value="' . esc_attr( $title ) . '" data-saved="' . esc_attr( $title ) . '" placeholder="' . esc_attr( self::default_title( $post ) ) . '" aria-describedby="ariseo-btc-' . esc_attr( (string) $id ) . '" />';
		echo '<span class="ariseo-bulk-count" id="ariseo-btc-' . esc_attr( (string) $id ) . '"></span></div>';
		echo '<div class="ariseo-bulk-field"><label for="ariseo-bd-' . esc_attr( (string) $id ) . '">' . esc_html__( 'Meta description', 'ariseo' ) . '</label>';
		echo '<textarea id="ariseo-bd-' . esc_attr( (string) $id ) . '" class="large-text" rows="2" data-field="desc" data-max="160" data-saved="' . esc_attr( $desc ) . '" placeholder="' . esc_attr( self::default_desc( $post ) ) . '" aria-describedby="ariseo-bdc-' . esc_attr( (string) $id ) . '">' . esc_textarea( $desc ) . '</textarea>';
		echo '<span class="ariseo-bulk-count" id="ariseo-bdc-' . esc_attr( (string) $id ) . '"></span></div>';
		echo '</div>';
		echo '<div class="ariseo-bulk-actions"><button type="button" class="button ariseo-bulk-save" disabled>' . esc_html__( 'Save', 'ariseo' ) . '<span class="screen-reader-text"> ' . esc_html( $name ) . '</span></button> <span class="ariseo-bulk-msg" role="status"></span></div>';
		echo '</div>';
	}

	/**
	 * AJAX: save title and description for one or more posts.
	 */
	public static function ajax_save() {
		check_ajax_referer( 'ariseo_bulk', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'ariseo' ) ), 403 );
		}
		$items = isset( $_POST['items'] ) ? json_decode( wp_unslash( (string) $_POST['items'] ), true ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded, then each value sanitised in save_post_field().
		if ( ! is_array( $items ) || count( $items ) > 100 ) {
			wp_send_json_error( array( 'message' => __( 'Nothing to save.', 'ariseo' ) ), 400 );
		}
		$results = array();
		foreach ( $items as $item ) {
			$id   = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
			$post = $id ? get_post( $id ) : null;
			if ( ! $post || ! isset( self::post_types()[ $post->post_type ] ) || ! AriSEO_Roles::can_edit_seo( $id ) ) {
				$results[] = array(
					'id' => $id,
					'ok' => false,
				);
				continue;
			}
			$ok = true;
			foreach ( array( 'title', 'desc' ) as $field ) {
				if ( array_key_exists( $field, $item ) ) {
					AriSEO_Meta::save_post_field( $id, $field, (string) $item[ $field ] );
					$stored = AriSEO_Meta::post( $id, $field );
					// Confirm the write: the stored value must equal what was sent, after the same clean-up.
					$ok = $ok && AriSEO_Meta::sanitize( (string) $item[ $field ], AriSEO_Meta::fields()[ $field ] ) === $stored;
				}
			}
			$results[] = array(
				'id'    => $id,
				'ok'    => $ok,
				'title' => AriSEO_Meta::post( $id, 'title' ),
				'desc'  => AriSEO_Meta::post( $id, 'desc' ),
			);
		}
		wp_send_json_success( array( 'results' => $results ) );
	}

	/**
	 * Quick Edit fields (shown in the SEO column's slot).
	 *
	 * @param string $column    Column.
	 * @param string $post_type Post type.
	 */
	public static function quick_edit_box( $column, $post_type ) {
		if ( 'ariseo' !== $column || ! isset( self::post_types()[ $post_type ] ) ) {
			return;
		}
		wp_nonce_field( 'ariseo_qe', 'ariseo_qe_nonce' );
		echo '<fieldset class="inline-edit-col-left ariseo-qe"><legend class="inline-edit-legend">' . esc_html__( 'SEO', 'ariseo' ) . '</legend><div class="inline-edit-col">';
		echo '<label><span class="title">' . esc_html__( 'SEO title', 'ariseo' ) . '</span><span class="input-text-wrap"><input type="text" name="ariseo_qe[title]" class="ariseo-qe-title" /></span></label>';
		echo '<label><span class="title">' . esc_html__( 'Description', 'ariseo' ) . '</span><span class="input-text-wrap"><textarea name="ariseo_qe[desc]" class="ariseo-qe-desc" rows="2"></textarea></span></label>';
		echo '<label><span class="title">' . esc_html__( 'Keyphrase', 'ariseo' ) . '</span><span class="input-text-wrap"><input type="text" name="ariseo_qe[focus]" class="ariseo-qe-focus" /></span></label>';
		echo '<label><span class="title">' . esc_html__( 'In search', 'ariseo' ) . '</span><select name="ariseo_qe[noindex]" class="ariseo-qe-noindex">';
		echo '<option value="">' . esc_html__( 'Default for this type', 'ariseo' ) . '</option><option value="2">' . esc_html__( 'Yes (index)', 'ariseo' ) . '</option><option value="1">' . esc_html__( 'No (noindex)', 'ariseo' ) . '</option></select></label>';
		echo '</div></fieldset>';
	}

	/**
	 * Save Quick Edit fields.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function quick_edit_save( $post_id, $post ) {
		if ( ! isset( $_POST['ariseo_qe'], $_POST['ariseo_qe_nonce'] ) || ! is_array( $_POST['ariseo_qe'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ariseo_qe_nonce'] ) ), 'ariseo_qe' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! AriSEO_Roles::can_edit_seo( $post_id ) || ! isset( self::post_types()[ $post->post_type ] ) ) {
			return;
		}
		$data = wp_unslash( $_POST['ariseo_qe'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitised in save_post_field().
		foreach ( array( 'title', 'desc', 'focus', 'noindex' ) as $field ) {
			if ( isset( $data[ $field ] ) ) {
				AriSEO_Meta::save_post_field( $post_id, $field, (string) $data[ $field ] );
			}
		}
	}

	/**
	 * Hidden values in the list row that Quick Edit reads.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function quick_edit_data( $post_id ) {
		$out = '<div class="hidden ariseo-qe-data"';
		foreach ( array( 'title', 'desc', 'focus', 'noindex' ) as $field ) {
			$out .= ' data-' . $field . '="' . esc_attr( AriSEO_Meta::post( $post_id, $field ) ) . '"';
		}
		return $out . '></div>';
	}
}
