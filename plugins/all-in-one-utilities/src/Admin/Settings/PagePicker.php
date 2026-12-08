<?php
/**
 * Searchable "choose a page" settings field.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The `page` field type: a search box that finds published pages as you
 * type and stores the chosen page's ID (0 for the field's `none_label`
 * choice, e.g. "Homepage"). Unlike a plain select it never loads every
 * page, so it stays quick on sites with thousands of them.
 *
 * Field args:
 *   - `post_type`  the post type to search (default 'page');
 *   - `none_label` the label of the 0 choice, listed first (default "None").
 *
 * The type-ahead script in admin-settings.js posts to the AJAX action
 * below with `aiouAdmin.pagePicker.nonce`.
 */
final class PagePicker {

	public const AJAX = 'aiou_page_search';

	public const NONCE = 'aiou-page-search';

	/**
	 * Results per search.
	 *
	 * @var int
	 */
	private const LIMIT = 20;

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'wp_ajax_' . self::AJAX, array( self::class, 'ajax_search' ) );
	}

	/**
	 * Published posts of $post_type whose title matches $term (the most
	 * recently changed ones when $term is empty). A number also finds
	 * the post with that ID.
	 *
	 * @param string $term      Search text.
	 * @param string $post_type Post type.
	 * @return array<int,array{id:int,title:string,path:string,url:string}>
	 */
	public static function search( string $term, string $post_type = 'page' ): array {

		$term = trim( $term );
		$args = array(
			'post_type'              => $post_type,
			'post_status'            => 'publish',
			'posts_per_page'         => self::LIMIT,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'ignore_sticky_posts'    => true,
			'suppress_filters'       => false,
		);

		if ( '' === $term ) {
			$args['orderby'] = 'modified';
			$args['order']   = 'DESC';
		} else {
			$args['s']              = $term;
			$args['search_columns'] = array( 'post_title' );
			$args['orderby']        = 'relevance';
		}

		$posts = get_posts( $args );

		if ( ctype_digit( $term ) ) {
			$by_id = get_post( (int) $term );
			if ( $by_id && $post_type === $by_id->post_type && 'publish' === $by_id->post_status ) {
				array_unshift( $posts, $by_id );
			}
		}

		$results = array();

		foreach ( $posts as $post ) {
			$results[ $post->ID ] = self::item( $post );
		}

		return array_values( $results );
	}

	/**
	 * One result: ID, title, URL, and the page's path (e.g. /about/team/)
	 * so pages with the same title can be told apart.
	 *
	 * @param \WP_Post $post Post.
	 * @return array{id:int,title:string,path:string,url:string}
	 */
	public static function item( \WP_Post $post ): array {

		$permalink = (string) get_permalink( $post );
		$home      = (string) home_url();

		return array(
			'id'    => (int) $post->ID,
			'title' => self::title( $post ),
			'path'  => str_starts_with( $permalink, $home ) ? (string) substr( $permalink, strlen( $home ) ) : $permalink,
			'url'   => $permalink,
		);
	}

	/**
	 * A post's title for display, with a fallback for untitled ones.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function title( \WP_Post $post ): string {

		$title = trim( wp_strip_all_tags( get_the_title( $post ) ) );

		/* translators: %d: post ID */
		return '' !== $title ? html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) : sprintf( __( '(no title) #%d', 'all-in-one-utilities' ), $post->ID );
	}

	/**
	 * The stored value, if it's still a published post of $post_type.
	 *
	 * @param mixed  $value     Raw value.
	 * @param string $post_type Post type.
	 * @return int Post ID, or 0.
	 */
	public static function sanitize( $value, string $post_type = 'page' ): int {

		$id   = absint( $value );
		$post = $id ? get_post( $id ) : null;

		return ( $post && $post_type === $post->post_type && 'publish' === $post->post_status ) ? $id : 0;
	}

	/**
	 * AJAX: search for the type-ahead.
	 *
	 * @return void
	 */
	public static function ajax_search(): void {

		check_ajax_referer( self::NONCE );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}

		$post_type = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'page';
		$term      = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';

		if ( ! post_type_exists( $post_type ) || ! is_post_type_viewable( $post_type ) ) {
			wp_send_json_error( null, 400 );
		}

		wp_send_json_success( array( 'items' => self::search( $term, $post_type ) ) );
	}

	/**
	 * Render the field.
	 *
	 * @param Field  $field Field.
	 * @param mixed  $value Stored post ID.
	 * @param string $name  Name attr.
	 * @param string $id    Id attr (the search box, so the row's label points at it).
	 * @return void
	 */
	public static function render( Field $field, $value, string $name, string $id ): void {

		$post_type  = (string) ( $field->args['post_type'] ?? 'page' );
		$none_label = (string) ( $field->args['none_label'] ?? __( 'None', 'all-in-one-utilities' ) );
		$selected   = self::sanitize( $value, $post_type );
		$post       = $selected ? get_post( $selected ) : null;
		$current    = $post ? self::item( $post ) : null;
		$list_id    = $id . '-results';
		$type       = get_post_type_object( $post_type );
		$plural     = $type ? strtolower( (string) $type->labels->name ) : $post_type;
		?>
		<div class="aiou-page-picker" data-post-type="<?php echo esc_attr( $post_type ); ?>" data-none-label="<?php echo esc_attr( $none_label ); ?>" data-none-url="<?php echo esc_url( home_url( '/' ) ); ?>">
			<input type="hidden" class="aiou-page-picker__value" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $selected ); ?>" />
			<div class="aiou-page-picker__field">
				<span class="dashicons dashicons-search" aria-hidden="true"></span>
				<input
					type="text"
					id="<?php echo esc_attr( $id ); ?>"
					class="aiou-page-picker__input"
					value="<?php echo esc_attr( $current ? $current['title'] : $none_label ); ?>"
					data-selected-label="<?php echo esc_attr( $current ? $current['title'] : $none_label ); ?>"
					placeholder="<?php echo esc_attr( sprintf( /* translators: %s: post type plural, e.g. "pages" */ __( 'Search %s…', 'all-in-one-utilities' ), $plural ) ); ?>"
					autocomplete="off"
					spellcheck="false"
					role="combobox"
					aria-autocomplete="list"
					aria-expanded="false"
					aria-controls="<?php echo esc_attr( $list_id ); ?>"
				/>
				<span class="aiou-page-picker__caret" aria-hidden="true"></span>
			</div>
			<ul class="aiou-page-picker__results" id="<?php echo esc_attr( $list_id ); ?>" role="listbox" hidden></ul>
			<p class="aiou-page-picker__status screen-reader-text" aria-live="polite"></p>
			<p class="aiou-page-picker__current">
				<a href="<?php echo esc_url( $current ? $current['url'] : home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer"><span class="aiou-page-picker__path"><?php echo esc_html( $current ? $current['path'] : '/' ); ?></span><span class="dashicons dashicons-external" aria-hidden="true"></span><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'all-in-one-utilities' ); ?></span></a>
			</p>
		</div>
		<?php
		if ( ! empty( $field->args['description'] ) ) {
			echo '<p class="description">' . esc_html( (string) $field->args['description'] ) . '</p>';
		}
	}
}
