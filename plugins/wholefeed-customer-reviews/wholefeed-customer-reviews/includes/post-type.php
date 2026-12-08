<?php
/**
 * The "Review" custom post type and its admin list screen.
 *
 * @package Wholefeed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin mark (speech bubble with a star) as a data URI for the admin
 * menu. Single colour so WordPress can tint it to the admin colour scheme.
 *
 * @return string
 */
function wholefeed_menu_icon() {

	$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256">'
		. '<path fill="black" fill-rule="evenodd" d="M60 36H196A36 36 0 0 1 232 72V156A36 36 0 0 1 196 192H108L64 232V192H60A36 36 0 0 1 24 156V72A36 36 0 0 1 60 36ZM128 66L140.4 98.5L175.2 100.2L148 122.1L157 155.7L128 136.5L99 155.7L108 122.1L80.8 100.2L115.6 98.5Z"/>'
		. '</svg>';

	return 'data:image/svg+xml;base64,' . base64_encode( $svg );
}

/**
 * Register the post type.
 */
function wholefeed_register_post_type() {

	$labels = array(
		'name'               => _x( 'Reviews', 'post type general name', 'wholefeed-customer-reviews' ),
		'singular_name'      => _x( 'Review', 'post type singular name', 'wholefeed-customer-reviews' ),
		'menu_name'          => _x( 'Reviews', 'admin menu', 'wholefeed-customer-reviews' ),
		'name_admin_bar'     => _x( 'Review', 'add new on admin bar', 'wholefeed-customer-reviews' ),
		'add_new'            => __( 'Add New', 'wholefeed-customer-reviews' ),
		'add_new_item'       => __( 'Add New Review', 'wholefeed-customer-reviews' ),
		'edit_item'          => __( 'Edit Review', 'wholefeed-customer-reviews' ),
		'new_item'           => __( 'New Review', 'wholefeed-customer-reviews' ),
		'view_item'          => __( 'View Review', 'wholefeed-customer-reviews' ),
		'all_items'          => __( 'All Reviews', 'wholefeed-customer-reviews' ),
		'search_items'       => __( 'Search Reviews', 'wholefeed-customer-reviews' ),
		'not_found'          => __( 'No reviews found.', 'wholefeed-customer-reviews' ),
		'not_found_in_trash' => __( 'No reviews found in Trash.', 'wholefeed-customer-reviews' ),
	);

	register_post_type(
		'wholefeed_review',
		array(
			'labels'            => $labels,
			'description'       => __( 'Customer reviews displayed by the [wholefeed_reviews] shortcode.', 'wholefeed-customer-reviews' ),

			// Reviews have no public pages of their own.
			'public'            => false,
			'has_archive'       => false,
			'rewrite'           => false,
			'exclude_from_search' => true,

			// ...but do have an admin screen.
			'show_ui'           => true,
			'show_in_menu'      => true,
			'show_in_admin_bar' => true,
			'show_in_rest'      => false,

			// Only the title; every other field lives in the meta box.
			'supports'          => array( 'title' ),
			'menu_icon'         => wholefeed_menu_icon(),
			// Editors and administrators only: an Author could otherwise
			// publish reviews that change the rating shown on every page.
			'capability_type'   => 'post',
			'capabilities'      => array(
				'edit_posts'             => 'edit_others_posts',
				'create_posts'           => 'edit_others_posts',
				'publish_posts'          => 'edit_others_posts',
				'edit_published_posts'   => 'edit_others_posts',
				'edit_private_posts'     => 'edit_others_posts',
				'delete_posts'           => 'edit_others_posts',
				'delete_published_posts' => 'edit_others_posts',
				'delete_private_posts'   => 'edit_others_posts',
				'delete_others_posts'    => 'edit_others_posts',
				'read_private_posts'     => 'edit_others_posts',
			),
			'map_meta_cap'      => true,
		)
	);

	// Categories: tag reviews by service or product and show the matching
	// subset on each page with category="..." on the shortcode or block.
	register_taxonomy(
		'wholefeed_review_category',
		'wholefeed_review',
		array(
			'labels'            => array(
				'name'          => _x( 'Review Categories', 'taxonomy general name', 'wholefeed-customer-reviews' ),
				'singular_name' => _x( 'Review Category', 'taxonomy singular name', 'wholefeed-customer-reviews' ),
				'menu_name'     => __( 'Categories', 'wholefeed-customer-reviews' ),
				'all_items'     => __( 'All Categories', 'wholefeed-customer-reviews' ),
				'edit_item'     => __( 'Edit Category', 'wholefeed-customer-reviews' ),
				'update_item'   => __( 'Update Category', 'wholefeed-customer-reviews' ),
				'add_new_item'  => __( 'Add New Category', 'wholefeed-customer-reviews' ),
				'new_item_name' => __( 'New Category Name', 'wholefeed-customer-reviews' ),
				'search_items'  => __( 'Search Categories', 'wholefeed-customer-reviews' ),
				'not_found'     => __( 'No categories found.', 'wholefeed-customer-reviews' ),
			),
			'description'       => __( 'Group reviews by service or product, e.g. "Mortgage advice", then show a category on its own page.', 'wholefeed-customer-reviews' ),
			'public'            => false,
			'show_ui'           => true,
			'show_in_menu'      => true,
			'show_admin_column' => true,
			'show_in_rest'      => false,
			'hierarchical'      => true,
			'rewrite'           => false,
			'query_var'         => false,
		)
	);
}
add_action( 'init', 'wholefeed_register_post_type' );


/* ------------------------------------------------------------------
 * Admin list columns
 * ---------------------------------------------------------------- */

/**
 * Add Reviewer / Rating / Source / Review date / Shown columns.
 *
 * @param array $columns Existing columns.
 * @return array
 */
function wholefeed_admin_columns( $columns ) {

	$new = array();

	foreach ( $columns as $key => $label ) {

		if ( 'date' === $key ) {
			$new['wholefeed_reviewer']    = __( 'Reviewer', 'wholefeed-customer-reviews' );
			$new['wholefeed_rating']      = __( 'Rating', 'wholefeed-customer-reviews' );
			$new['wholefeed_source']      = __( 'Source', 'wholefeed-customer-reviews' );
			$new['wholefeed_review_date'] = __( 'Review date', 'wholefeed-customer-reviews' );
			$new['wholefeed_shown']       = __( 'Shown', 'wholefeed-customer-reviews' );
			$new['wholefeed_pinned']      = __( 'Pinned', 'wholefeed-customer-reviews' );
		}

		$new[ $key ] = $label;
	}

	return $new;
}
add_filter( 'manage_wholefeed_review_posts_columns', 'wholefeed_admin_columns' );

/**
 * Render the custom column cells.
 *
 * @param string $column  Column key.
 * @param int    $post_id Post ID.
 */
function wholefeed_admin_column_content( $column, $post_id ) {

	switch ( $column ) {

		case 'wholefeed_reviewer':
			echo esc_html( get_post_meta( $post_id, '_wholefeed_reviewer_name', true ) );
			break;

		case 'wholefeed_rating':
			$rating = (int) get_post_meta( $post_id, '_wholefeed_rating', true );

			if ( $rating < 1 || $rating > 5 ) {
				echo '&mdash;';
				break;
			}

			echo '<span class="if-admin-stars" aria-hidden="true">'
				. esc_html( str_repeat( '★', $rating ) . str_repeat( '☆', 5 - $rating ) )
				. '</span>';
			echo '<span class="screen-reader-text">'
				/* translators: %d: star rating 1-5 */
				. esc_html( sprintf( _n( '%d star', '%d stars', $rating, 'wholefeed-customer-reviews' ), $rating ) )
				. '</span>';
			break;

		case 'wholefeed_source':
			$source = wholefeed_get_review_source( $post_id );
			echo esc_html( $source['label'] );
			break;

		case 'wholefeed_review_date':
			echo esc_html( wholefeed_format_date( get_post_meta( $post_id, '_wholefeed_review_date', true ) ) );
			break;

		case 'wholefeed_shown':
			$reason = wholefeed_hidden_reason( $post_id );

			if ( '' === $reason ) {
				esc_html_e( 'Yes', 'wholefeed-customer-reviews' );
			} else {
				/* translators: %s: why the review is hidden, e.g. Spam or fake */
				echo '<span class="if-admin-hidden">' . esc_html( sprintf( __( 'Hidden: %s', 'wholefeed-customer-reviews' ), wholefeed_hidden_reason_label( $reason ) ) ) . '</span>';
			}
			break;

		case 'wholefeed_pinned':
			echo ( '1' === get_post_meta( $post_id, '_wholefeed_pinned', true ) )
				? esc_html__( 'Pinned', 'wholefeed-customer-reviews' )
				: '<span class="if-admin-hidden">&mdash;</span>';
			break;
	}
}
add_action( 'manage_wholefeed_review_posts_custom_column', 'wholefeed_admin_column_content', 10, 2 );

/**
 * Make rating and review date sortable.
 *
 * @param array $columns Sortable columns.
 * @return array
 */
function wholefeed_admin_sortable_columns( $columns ) {

	$columns['wholefeed_rating']      = 'wholefeed_rating';
	$columns['wholefeed_review_date'] = 'wholefeed_review_date';

	return $columns;
}
add_filter( 'manage_edit-wholefeed_review_sortable_columns', 'wholefeed_admin_sortable_columns' );

/**
 * Source filter dropdown above the list table.
 *
 * @param string $post_type Current post type.
 */
function wholefeed_admin_source_filter( $post_type ) {

	if ( 'wholefeed_review' !== $post_type ) {
		return;
	}

	// Read-only filter on a GET list screen: no nonce needed.
	$current = isset( $_GET['wholefeed_source'] ) ? sanitize_key( wp_unslash( $_GET['wholefeed_source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	?>
	<label for="if-filter-source" class="screen-reader-text"><?php esc_html_e( 'Filter by source', 'wholefeed-customer-reviews' ); ?></label>
	<select name="wholefeed_source" id="if-filter-source">
		<option value=""><?php esc_html_e( 'All sources', 'wholefeed-customer-reviews' ); ?></option>
		<?php foreach ( wholefeed_get_sources() as $key => $source ) : ?>
			<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $current, $key ); ?>>
				<?php echo esc_html( $source['label'] ); ?>
			</option>
		<?php endforeach; ?>
	</select>
	<?php
	$category = isset( $_GET['wholefeed_review_category'] ) ? sanitize_title( wp_unslash( $_GET['wholefeed_review_category'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	wp_dropdown_categories(
		array(
			'taxonomy'        => 'wholefeed_review_category',
			'name'            => 'wholefeed_review_category',
			'id'              => 'if-filter-category',
			'show_option_all' => __( 'All categories', 'wholefeed-customer-reviews' ),
			'hide_empty'      => false,
			'hide_wholefeed_empty'   => true,
			'value_field'     => 'slug',
			'selected'        => $category,
			'hierarchical'    => true,
			'orderby'         => 'name',
		)
	);
}
add_action( 'restrict_manage_posts', 'wholefeed_admin_source_filter' );

/**
 * Apply sorting and the source filter to the admin list query.
 *
 * @param WP_Query $query The query.
 */
function wholefeed_admin_list_query( $query ) {

	if ( ! is_admin() || ! $query->is_main_query() || 'wholefeed_review' !== $query->get( 'post_type' ) ) {
		return;
	}

	$orderby = $query->get( 'orderby' );

	if ( 'wholefeed_rating' === $orderby ) {
		$query->set( 'meta_key', '_wholefeed_rating' );
		$query->set( 'orderby', 'meta_value_num' );
	} elseif ( 'wholefeed_review_date' === $orderby ) {
		$query->set( 'meta_key', '_wholefeed_review_date' );
		$query->set( 'orderby', 'meta_value' );
	}

	$source = isset( $_GET['wholefeed_source'] ) ? sanitize_key( wp_unslash( $_GET['wholefeed_source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	if ( '' !== $source ) {

		$meta_query = (array) $query->get( 'meta_query' );

		if ( 'direct' === $source ) {
			// Reviews saved before sources existed have no meta: treat as direct.
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'   => '_wholefeed_source',
					'value' => 'direct',
				),
				array(
					'key'     => '_wholefeed_source',
					'compare' => 'NOT EXISTS',
				),
			);
		} else {
			$meta_query[] = array(
				'key'   => '_wholefeed_source',
				'value' => $source,
			);
		}

		$query->set( 'meta_query', $meta_query );
	}

	$category = isset( $_GET['wholefeed_review_category'] ) ? sanitize_title( wp_unslash( $_GET['wholefeed_review_category'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	if ( '' !== $category && '0' !== $category ) {

		$tax_query   = (array) $query->get( 'tax_query' );
		$tax_query[] = array(
			'taxonomy' => 'wholefeed_review_category',
			'field'    => 'slug',
			'terms'    => $category,
		);

		$query->set( 'tax_query', $tax_query );
	}
}
add_action( 'pre_get_posts', 'wholefeed_admin_list_query' );

/* ------------------------------------------------------------------
 * Bulk actions: re-tag the source or toggle visibility for many
 * reviews at once (handy after upgrading from 1.x, where every
 * review was implicitly a Google review).
 * ---------------------------------------------------------------- */

/**
 * Add the bulk actions to the dropdown.
 *
 * @param array $actions Existing bulk actions.
 * @return array
 */
function wholefeed_bulk_actions( $actions ) {

	foreach ( wholefeed_get_sources() as $key => $source ) {
		/* translators: %s: source name, e.g. Google */
		$actions[ 'wholefeed_source_' . $key ] = sprintf( __( 'Set source: %s', 'wholefeed-customer-reviews' ), $source['label'] );
	}

	// Hiding needs a reason, so it is done review by review, not in bulk.
	$actions['wholefeed_show']  = __( 'Show on website', 'wholefeed-customer-reviews' );
	$actions['wholefeed_pin']   = __( 'Pin to the top', 'wholefeed-customer-reviews' );
	$actions['wholefeed_unpin'] = __( 'Unpin', 'wholefeed-customer-reviews' );

	return $actions;
}
add_filter( 'bulk_actions-edit-wholefeed_review', 'wholefeed_bulk_actions' );

/**
 * Apply a bulk action. WordPress has already verified the bulk nonce.
 *
 * @param string $redirect Redirect URL.
 * @param string $action   Action key.
 * @param int[]  $post_ids Selected post IDs.
 * @return string
 */
function wholefeed_handle_bulk_actions( $redirect, $action, $post_ids ) {

	$changed = 0;

	if ( 0 === strpos( $action, 'wholefeed_source_' ) ) {

		$source = substr( $action, strlen( 'wholefeed_source_' ) );

		if ( ! array_key_exists( $source, wholefeed_get_sources() ) ) {
			return $redirect;
		}

		foreach ( $post_ids as $post_id ) {
			if ( current_user_can( 'edit_post', $post_id ) ) {
				update_post_meta( $post_id, '_wholefeed_source', $source );
				$changed++;
			}
		}

	} elseif ( 'wholefeed_show' === $action ) {

		foreach ( $post_ids as $post_id ) {
			if ( current_user_can( 'edit_post', $post_id ) ) {
				wholefeed_set_visibility( $post_id, '' );
				$changed++;
			}
		}

	} elseif ( 'wholefeed_pin' === $action || 'wholefeed_unpin' === $action ) {

		foreach ( $post_ids as $post_id ) {
			if ( current_user_can( 'edit_post', $post_id ) ) {
				update_post_meta( $post_id, '_wholefeed_pinned', 'wholefeed_pin' === $action ? '1' : '0' );
				$changed++;
			}
		}

	} else {
		return $redirect;
	}

	return add_query_arg( 'wholefeed_bulk_changed', $changed, remove_query_arg( 'wholefeed_bulk_changed', $redirect ) );
}
add_filter( 'handle_bulk_actions-edit-wholefeed_review', 'wholefeed_handle_bulk_actions', 10, 3 );

/**
 * Confirmation notice after a bulk action.
 */
function wholefeed_bulk_notice() {

	if ( ! isset( $_GET['wholefeed_bulk_changed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		return;
	}

	$screen = get_current_screen();

	if ( ! $screen || 'edit-wholefeed_review' !== $screen->id ) {
		return;
	}

	$count = absint( $_GET['wholefeed_bulk_changed'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	printf(
		'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
		/* translators: %d: number of reviews */
		esc_html( sprintf( _n( '%d review updated.', '%d reviews updated.', $count, 'wholefeed-customer-reviews' ), $count ) )
	);
}
add_action( 'admin_notices', 'wholefeed_bulk_notice' );

/**
 * Small amount of admin CSS for the list table and meta box.
 */
function wholefeed_admin_styles() {

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $screen || 'wholefeed_review' !== $screen->post_type ) {
		return;
	}

	$css = '.if-admin-stars{color:#f5a623;letter-spacing:1px;font-size:15px}'
		. '.if-admin-hidden{color:#a7aaad}'
		. '.if-admin-warn{color:#b32d2e;font-weight:600}'
		. '.column-wholefeed_rating{width:110px}.column-wholefeed_shown{width:170px}'
		. '.if-review-fields .if-field{margin:0 0 18px}'
		. '.if-review-fields label strong{display:block;margin-bottom:4px}'
		. '.if-review-fields .description{margin-top:4px}';

	wp_add_inline_style( 'common', $css );
}
add_action( 'admin_enqueue_scripts', 'wholefeed_admin_styles' );

/**
 * Notices after updating to 3.0.0, on the Reviews list only: reviews
 * hidden without a reason, and the removed automatic rating filter.
 */
function wholefeed_moderation_notices() {

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $screen || 'edit-wholefeed_review' !== $screen->id || ! current_user_can( 'edit_others_posts' ) ) {
		return;
	}

	$needed = get_posts(
		array(
			'post_type'      => 'wholefeed_review',
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin screens only.
				array(
					'key'   => '_wholefeed_hidden_reason',
					'value' => WHOLEFEED_REASON_NEEDED,
				),
			),
		)
	);

	if ( $needed ) {
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Some reviews were hidden before hiding needed a reason. Open each one marked "Hidden: Reason needed" in the Shown column and choose why it is hidden (spam, abusive, personal information, not about this business, or duplicate), or show it again. Until then, visitors are told these reviews are not shown.', 'wholefeed-customer-reviews' ) . '</p></div>';
	}

	$min = (int) get_option( 'wholefeed_rating_filter_removed', 0 );

	if ( $min > 0 ) {
		echo '<div class="notice notice-info is-dismissible if-reviews-filter-removed"><p>' . esc_html(
			sprintf(
				/* translators: %d: the old minimum star rating */
				__( 'The "Automatically hide low ratings" setting has been removed: hiding reviews because of their rating misleads visitors and is not allowed under consumer law in many countries. Reviews rated below %d stars that it hid are shown again. A review can still be hidden for being spam, abusive, personal information, not about this business, or a duplicate.', 'wholefeed-customer-reviews' ),
				$min
			)
		) . '</p></div>';
		delete_option( 'wholefeed_rating_filter_removed' );
	}
}
add_action( 'admin_notices', 'wholefeed_moderation_notices' );
